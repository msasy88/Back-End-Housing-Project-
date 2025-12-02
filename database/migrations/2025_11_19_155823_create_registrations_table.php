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
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();

            // ربط الطالبة مقدمة الطلب
            $table->foreignId('student_id')->constrained('users')->onDelete('cascade');
            
            // ربط السكن المطلوب
            $table->foreignId('housing_id')->constrained('housings')->onDelete('cascade');

            // معلومات الطالبة المطلوبة عند التقديم
            $table->string('applicant_name')->nullable(false)->comment('Full name of the student applicant');
            $table->string('university_number')->nullable(false)->comment('University / Student number');
            $table->string('university_name')->nullable(false)->comment('Name of the university');
            $table->string('major')->nullable(false)->comment('Student major');
            $table->string('study_level')->nullable(false)->comment('Study level or year (e.g., 1,2,3,4 or Freshman)');
            $table->string('phone')->nullable(false)->comment('Contact phone number');
            $table->string('city_of_origin')->nullable(false)->comment('City the student comes from');

            $table->text('details')->nullable()->comment('Any specific requests or details from the student');

            // حالة طلب التسجيل (موافقة المالك)
            $table->enum('status', ['pending', 'accepted', 'rejected'])->default('pending');

            $table->timestamp('accepted_at')->nullable();

            $table->timestamps();
            
            // لمنع الطالبة من تقديم أكثر من طلب على نفس السكن في حالة الـ pending
            $table->unique(['student_id', 'housing_id']); 
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};