<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housing_features', function (Blueprint $table) {
            $table->id();
            // ربط الميزة بالسكن
            $table->foreignId('housing_id')->constrained('housings')->onDelete('cascade');
            $table->string('name'); // مثال: "واي فاي مجاني", "صالة رياضية"
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housing_features');
    }
};