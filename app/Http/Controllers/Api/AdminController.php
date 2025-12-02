<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Validation\Rule;
use App\Models\Housing; 


class AdminController extends Controller
{
    /*
     * Controller خاص بمهام المدير العام (Admin):
     * - مراجعة الموافقات على الملاك والسكنات
     * - إدارة المستخدمين والسكنات (حذف، عرض)
     *
     * ملاحظات:
     * - جميع هذه الدوال يجب أن تُحمي بواسطة middleware يتحقق من أن المستخدم 'admin'
     * - العمليات الحذفة تفترض وجود قيود onDelete('cascade') في المايجريشنز لحذف الموارد المرتبطة
     */
    /**
     * عرض قائمة الملاك الجدد الذين لم تتم الموافقة عليهم بعد.
     */
    public function getPendingOwners()
    {
        // استرجاع المستخدمين الذين دورهم 'owner' ولم تتم الموافقة عليهم بعد
        // تُستخدم هذه القائمة في لوحة المدير لعرض طلبات توثيق المالكين الجدد
        $owners = User::where('role', 'owner')
                      ->where('is_verified', false)
                      ->latest()
                      ->get();

        return response()->json($owners);
    }

    /**
     * الموافقة على مالك سكن جديد.
     */
    public function approveOwner(User $owner)
    {
        // تحقق سريع: يجب أن يكون الهدف صاحب دور 'owner' ولم تتم الموافقة عليه مسبقاً
        if ($owner->role !== 'owner' || $owner->is_verified) {
            return response()->json(['message' => 'Invalid or already approved owner.'], 400);
        }

        // وضع علامة التحقق وحفظ التغيير
        $owner->is_verified = true;
        $owner->save();

        return response()->json([
            'message' => 'Owner approved successfully.',
            'owner' => $owner
        ]);
    }
    
    /**
     * رفض مالك سكن جديد.
     */
    public function rejectOwner(User $owner)
    {
        // نفس تحقق الموافقة: يجب أن يكون مالكاً وغير موثق
        if ($owner->role !== 'owner' || $owner->is_verified) {
            return response()->json(['message' => 'Invalid or already approved owner.'], 400);
        }

        // قرار الرفض هنا لا يحذف الحساب افتراضياً؛ يمكنك تعديل السلوك حسب السياسة (مثلاً حذف أو وسم)
        return response()->json([
            'message' => 'Owner rejected. Account status remains unverified.',
            'owner' => $owner
        ]);
    }



    public function getPendingHousings()
    {
        // جلب كل السكنات التي في حالة انتظار (pending) ليقرر المدير قبولها أو رفضها
        $housings = Housing::where('status', 'pending')
                            ->with('owner:id,name,email') // جلب بيانات المالك لتسهيل اتخاذ القرار
                            ->latest()
                            ->get();

        return response()->json($housings);
    }
    
    /**
     * الموافقة على سكن معلق لجعله متاحاً للطلاب.
     */
    public function approveHousing(Housing $housing)
    {
        // الموافقة على السكن: تحويل الحالة إلى 'approved' وجعله متاحاً
        if ($housing->status !== 'pending') {
            return response()->json(['message' => 'Housing already processed.'], 400);
        }

        $housing->status = 'approved';
        $housing->is_available = true;
        $housing->save();

        return response()->json([
            'message' => 'Housing approved and is now visible to students.',
            'housing' => $housing
        ]);
    }

    /**
     * رفض سكن معلق.
     */
    public function rejectHousing(Housing $housing)
    {
        // رفض السكن عن طريق وضع الحالة 'rejected'
        if ($housing->status !== 'pending') {
            return response()->json(['message' => 'Housing already processed.'], 400);
        }
        
        $housing->status = 'rejected';
        $housing->save();

        return response()->json([
            'message' => 'Housing rejected successfully.',
            'housing' => $housing
        ]);
    }



    public function indexUsers(Request $request)
    {
        // عرض المستخدمين مع إمكانية فلترة الدور
        // نستبعد المدير الحالي لمنع حذف/تعديل حسابه بسهولة
        $users = User::where('id', '!=', auth()->id())
                     ->when($request->role, function ($query, $role) {
                         return $query->where('role', $role);
                     })
                     ->orderByDesc('created_at')
                     ->get(['id', 'name', 'email', 'role', 'is_verified', 'created_at']);

        return response()->json($users);
    }

    /**
     * [DELETE] حذف حساب مستخدم (طالب أو مالك).
     * Route: /api/admin/users/{user}
     */
    public function deleteUser(User $user)
    {
        // لا تسمح بحذف حساب المدير نفسه أو حذف حسابات المديريين الآخرين
        if ($user->id === auth()->id() || $user->role === 'admin') {
            return response()->json([
                'message' => 'Unauthorized: Cannot delete admin accounts.'
            ], 403);
        }

        // حذف المستخدم؛ يعتمد السلوك على قيود الـ DB (cascade) للتنظيف التلقائي
        $user->delete();

        return response()->json([
            'message' => "User ({$user->name}, role: {$user->role}) deleted successfully."
        ], 200);
    }

    public function indexHousings()
    {
        // جلب كل السكنات لعرضها في لوحة المدير مع بيانات المالك الأساسية
        $housings = Housing::with('owner:id,name,email')
                            ->latest()
                            ->get();

        return response()->json($housings);
    }

    /**
     * [DELETE] حذف سكن من التطبيق بشكل نهائي.
     * Route: /api/admin/housings/{housing}
     */
    public function deleteHousing(Housing $housing)
    {
        // حذف السكن نهائياً من النظام
        // تأكد من أن الـ Migrations قد عرّفت علاقات cascade لحذف الموارد المرتبطة
        $housing->delete();

        return response()->json([
            'message' => "Housing '{$housing->name}' (ID: {$housing->id}) has been permanently deleted."
        ], 200);
    }

}