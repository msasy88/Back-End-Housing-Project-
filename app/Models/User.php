<?php

namespace App\Models;

// ... use Statements ...
use Laravel\Sanctum\HasApiTokens; // <--- تأكد من وجود هذه
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;



class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable; // <--- أضف HasApiTokens هنا
    protected $table='users';
    // ... (باقي الموديل)
    protected $fillable = [
        'name',
        'email',
        'password',
        'role', // <--- تأكد من وجودها
        'is_verified', // <--- تأكد من وجودها
    ];
    


    public function housings()
    {
        // Owner_id هو المفتاح الأجنبي في جدول Housings
        return $this->hasMany(Housing::class, 'owner_id'); 
    }

    /**
     * علاقات الطلبات التي قدمتها الطالبة (Registrations)
     */
    public function registrations()
    {
        return $this->hasMany(Registration::class, 'student_id');
    }

    /**
     * تقييمات الطالبة
     */
    public function ratings()
    {
        return $this->hasMany(Rating::class, 'student_id');
    }
}