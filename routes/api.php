<?php

use Illuminate\Support\Facades\Route;
// ----------------------------------------------------
// 1. استيراد الكنترولرات
// ----------------------------------------------------
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\Owner\HousingController; // Owner Housing/Registration Mgmt
use App\Http\Controllers\Api\Student\HousingController as StudentHousingController; // Public Housing View
use App\Http\Controllers\Api\Student\StudentController; // Student Actions (Registration, Profile, Rating)


// ----------------------------------------------------
// 2. مسارات عامة (Public Access) - لا تتطلب Token
// ----------------------------------------------------

// مسارات التسجيل وتسجيل الدخول
Route::post('register/student', [AuthController::class, 'registerStudent']);
Route::post('register/owner', [AuthController::class, 'registerOwner']);
Route::post('login', [AuthController::class, 'login']);

// مسارات عرض السكنات المعتمدة (لأي مستخدم/طالبة غير مسجلة)
Route::get('housings', [StudentHousingController::class, 'index']);
Route::get('housings/{housing}', [StudentHousingController::class, 'show']);
Route::get('housings/{housing}/ratings', [StudentHousingController::class, 'ratings']);


// ----------------------------------------------------
// 3. مسارات محمية (Protected - تتطلب Token)
// ----------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {

    // تسجيل الخروج (للجميع)
    Route::post('logout', [AuthController::class, 'logout']);

    // عرض وتحديث بروفايل المستخدم (محمية)
    Route::get('user/profile', [AuthController::class, 'profile']);
    Route::match(['put', 'patch'], 'user/password', [AuthController::class, 'updatePassword']);


    // ------------------------------------------------
    // 3.1 مسارات الطالبة (Student)
    // ------------------------------------------------
    Route::prefix('student')->group(function () {

        // إدارة طلبات التسجيل
        Route::post('registrations', [StudentController::class, 'storeRegistration']);
        Route::get('registrations', [StudentController::class, 'indexRegistrations']);

        // إدارة التقييمات
        Route::post('ratings', [StudentController::class, 'storeRating']);
    });


    // ------------------------------------------------
    // 3.2 مسارات المالك (Owner)
    // ------------------------------------------------
    Route::middleware([\App\Http\Middleware\OwnerMiddleware::class])->prefix('owner')->group(function () {

        // إدارة السكنات (CRUD للمالك)
        Route::get('housings', [HousingController::class, 'index']); // عرض كل سكنات المالك
        Route::post('housings', [HousingController::class, 'store']); // إنشاء سكن جديد
        Route::get('housings/{housing}', [HousingController::class, 'show']); // عرض سكن واحد
        Route::match(['put', 'patch'], 'housings/{housing}', [HousingController::class, 'update']); // تحديث سكن
        Route::delete('housings/{housing}', [HousingController::class, 'destroy']); // حذف سكن

        // إدارة طلبات التسجيل
        Route::get('registrations/pending', [HousingController::class, 'getPendingRegistrations']);
        Route::post('registrations/{registration}/accept', [HousingController::class, 'acceptRegistration']);
        Route::post('registrations/{registration}/reject', [HousingController::class, 'rejectRegistration']);
    });


    // ------------------------------------------------
    // 3.3 مسارات المدير العام (Admin) - النهائية
    // ------------------------------------------------
    Route::middleware([\App\Http\Middleware\AdminMiddleware::class])->prefix('admin')->group(function () {

        // إدارة الملاك المعلقين
        Route::get('owners/pending', [AdminController::class, 'getPendingOwners']);
        Route::post('owners/{owner}/approve', [AdminController::class, 'approveOwner']);
        Route::post('owners/{owner}/reject', [AdminController::class, 'rejectOwner']);

        // إدارة السكنات المعلقة
        Route::get('housings/pending', [AdminController::class, 'getPendingHousings']);
        Route::post('housings/{housing}/approve', [AdminController::class, 'approveHousing']);
        Route::post('housings/{housing}/reject', [AdminController::class, 'rejectHousing']);


        // إدارة وحذف جميع السكنات (الجديدة)
        Route::get('housings', [AdminController::class, 'indexHousings']); // عرض الكل
        Route::delete('housings/{housing}', [AdminController::class, 'deleteHousing']); // حذف سكن

        // إدارة حسابات المستخدمين
        Route::get('users', [AdminController::class, 'indexUsers']);
        Route::delete('users/{user}', [AdminController::class, 'deleteUser']);
    });
});