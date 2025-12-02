<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housing_images', function (Blueprint $table) {
            $table->id();
            // ربط الصورة بالسكن
            $table->foreignId('housing_id')->constrained('housings')->onDelete('cascade');
            $table->string('image_path'); // مسار حفظ الصورة في التخزين
            $table->boolean('is_main')->default(false); // لتحديد الصورة الرئيسية
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housing_images');
    }
};