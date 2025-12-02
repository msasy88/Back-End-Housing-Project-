<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('housings', function (Blueprint $table) {
            $table->id();

            // ربط السكن بمالكه (الذي دوره 'owner' في جدول users)
            $table->foreignId('owner_id')->constrained('users')->onDelete('cascade');

            $table->string('name');
            $table->string('address');
            $table->text('description')->nullable();
            $table->decimal('price', 8, 2)->comment('Avg or base price');
            $table->decimal('rating', 2, 1)->default(0.0);
            
            // حالة موافقة المدير على السكن
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            
            $table->boolean('is_available')->default(true);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('housings');
    }
};