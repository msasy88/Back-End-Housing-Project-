<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    /*
     * Controller لإدارة المصادقة (Auth):
     * - تسجيل طالب/طالبة جديدة
     * - تسجيل مالك جديد (يحتاج موافقة المدير لاحقاً)
     * - تسجيل الدخول والصلاحية (tokens)
     * - تسجيل الخروج
     * - عرض البروفايل وتغيير كلمة المرور للمستخدم الحالي
     *
     * ملاحظات أمان:
     * - كلمات المرور محفوظة باستخدام Hash::make
     * - عند تسجيل الدخول يتم حذف التوكنات القديمة وإنشاء توكن جديد
     */
    /**
     * تسجيل طالبة جديدة (Student).
     */
    public function registerStudent(Request $request)
    {
        // التحقق من بيانات التسجيل وإنشاء حساب دور 'student'
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'student', // الدور محدد كـ 'student'
            'is_verified' => true, // الطالب لا يحتاج توثيق من مدير عام
        ]);

        $token = $user->createToken('API Token of '. $user->name)->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token
        ], 201);
    }

    /**
     * تسجيل مالك سكن جديد (Owner).
     */
    public function registerOwner(Request $request)
    {
        // تسجيل مالك جديد؛ نضع is_verified=false ويحتاج المدير للموافقة لاحقاً
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'owner', // الدور محدد كـ 'owner'
            'is_verified' => false, // المالك يحتاج توثيق من المدير العام
        ]);

        // لا نعطي توكن حالياً لأنه غير موثق، لكن يمكن إعطاؤه لتسجيل الدخول
        $token = $user->createToken('API Token of '. $user->name)->plainTextToken;

        return response()->json([
            'message' => 'Owner registration successful. Awaiting admin approval.',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    /**
     * مسار تسجيل الدخول الموحد.
     */
    public function login(Request $request)
    {
        // توثيق بيانات الدخول، وإصدار توكن جديد
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        // التحقق من صحة كلمة المرور
        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials'
            ], 401);
        }
        
        // إذا كان الدور مالك وغير موثق، يمكن منع تسجيل الدخول لـ API
        // خيار: منع المالك غير الموثق من الوصول الكامل للـ API
        // حالياً نسمح بتسجيل الدخول لكن قد تكون صلاحياته محدودة عبر middleware آخر
        if ($user->role === 'owner' && !$user->is_verified) {
            // تعديل السلوك ممكن هنا إذا أردت منع تسجيل الدخول تماماً
        }


        // حذف التوكنات القديمة وإنشاء توكن جديد
        $user->tokens()->delete();
        $token = $user->createToken('API Token of '. $user->name)->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
            'role' => $user->role,
        ]);
    }

    /**
     * تسجيل الخروج
     */
    public function logout(Request $request)
    {
        // حذف التوكن الحالي فقط (تسجيل الخروج من هذا الجهاز/جلسة)
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully'
        ]);
    }

    /**
     * [GET] عرض بروفايل المستخدم الحالي
     */
    public function profile(Request $request)
    {
        // إرجاع بيانات المستخدم المصادق عليه حالياً
        return response()->json($request->user());
    }

    /**
     * [PUT] تغيير كلمة المرور للمستخدم الحالي
     */
    public function updatePassword(Request $request)
    {
        // تغيير كلمة المرور يتطلب إدخال كلمة المرور الحالية للتأكيد
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        // التحقق من كلمة المرور الحالية
        if (!\Illuminate\Support\Facades\Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 403);
        }

        // حفظ كلمة المرور الجديدة (مشفّرة)
        $user->password = \Illuminate\Support\Facades\Hash::make($validated['password']);
        $user->save();

        // اختياري: إلغاء توكنات الجلسات الأخرى مع الاحتفاظ بالتوكن الحالي
        $user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Password updated successfully.']);
    }
}