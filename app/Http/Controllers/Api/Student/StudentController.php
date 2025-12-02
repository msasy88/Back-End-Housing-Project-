<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Registration; // <--- هذا السطر هو الحل!
use App\Models\Housing;
use App\Models\Rating;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    /*
     * كنترولر خاص بإجراءات الطالبة (Student):
     * - تقديم طلب التسجيل في سكن معين (storeRegistration)
     * - عرض طلبات الطالبة (indexRegistrations)
     * - إرسال/تحديث التقييم للسكن (storeRating)
     *
     * ملاحظات عامة:
     * - عمليات الكتابة هنا (تقديم طلب، تقييم) تتطلب مصادقة المستخدم (auth:sanctum)
     * - يتم التحقق من دور المستخدم (role === 'student') قبل السماح بالعمليات الحساسة
     */
    /**
     * [POST] تقديم طلب تسجيل في سكن معين.
     * Route: /api/student/registrations
     */
    public function storeRegistration(Request $request)
    {
        // التحقق من صحة البيانات الواردة من العميل
        // نقبل تفاصيل الطالبة كجزء من سجل الطلب بهدف الاحتفاظ بنسخة ثابتة
        $validated = $request->validate([
            'housing_id' => 'required|exists:housings,id',

            // معلومات الطالبة المطلوبة
            'applicant_name' => 'required|string|max:255',
            'university_number' => 'required|string|max:100',
            'university_name' => 'required|string|max:255',
            'major' => 'required|string|max:255',
            'study_level' => 'required|string|max:100',
            'phone' => 'required|string|max:50',
            'city_of_origin' => 'required|string|max:255',

            'details' => 'nullable|string|max:500', // ملاحظات الطالبة
        ]);

        // جلب بيانات المستخدم المصادق عليه والتحقق من الدور
        // هذا يمنع أي مستخدم آخر (مثلاً: owner أو admin) من إرسال طلب تسجيل كطالبة
        $studentId = auth()->id();
        $user = auth()->user();

        if (!$user || ($user->role ?? null) !== 'student') {
            return response()->json(['message' => 'Only students can submit registrations.'], 403);
        }
        $housingId = $validated['housing_id'];

           // 1. التحقق من أن السكن معتمد ومتاح للطلبات
        $housing = Housing::find($housingId);
        if ($housing->status !== 'approved' || !$housing->is_available) {
             return response()->json(['message' => 'Cannot register: Housing is not approved or available.'], 400);
        }

        // 2. التحقق من عدم وجود طلب قائم بالفعل لنفس الطالبة على نفس السكن
        $existingRegistration = Registration::where('student_id', $studentId)
            ->where('housing_id', $housingId)
            ->whereIn('status', ['pending', 'accepted'])
            ->first();

        if ($existingRegistration) {
            $status = $existingRegistration->status === 'accepted' ? 'accepted' : 'pending';
            return response()->json([
                'message' => "You already have a $status registration for this housing.",
                'registration' => $existingRegistration
            ], 409); // 409 Conflict
        }

        // 3. إنشاء طلب التسجيل الجديد وملئه بمعلومات الطالبة
        // تخزين معلومات الطالبة داخل سجل الطلب يسمح بعرض نسخة ثابتة حتى لو تغيّرت في ملف المستخدم لاحقاً
        $registration = Registration::create([
            'student_id' => $studentId,
            'housing_id' => $housingId,

            // حفظ معلومات الطالبة ضمن سجل الطلب
            'applicant_name' => $validated['applicant_name'],
            'university_number' => $validated['university_number'],
            'university_name' => $validated['university_name'],
            'major' => $validated['major'],
            'study_level' => $validated['study_level'],
            'phone' => $validated['phone'],
            'city_of_origin' => $validated['city_of_origin'],

            'details' => $validated['details'] ?? null,
            'status' => 'pending', // يبدأ بـ 'pending' للموافقة من المالك
        ]);

        return response()->json([
            'message' => 'Registration request submitted successfully. Awaiting owner approval.',
            'registration' => $registration
        ], 201);
    }
    
    /**
     * [GET] عرض قائمة طلبات التسجيل الخاصة بالطالبة.
     * Route: /api/student/registrations
     */
    public function indexRegistrations()
    {
        // إرجاع كل طلبات الطالبة الحالية مع معلومات السكن الأساسية
        $registrations = Registration::where('student_id', auth()->id())
                                     ->with('housing:id,name,address')
                                     ->latest()
                                     ->get();
        return response()->json($registrations);
    }

    /**
     * [POST] حفظ أو تحديث تقييم لطالب على سكن
     * Route: /api/student/ratings
     */
    public function storeRating(Request $request)
    {
        // التحقق من صحة بيانات التقييم
        $validated = $request->validate([
            'housing_id' => 'required|exists:housings,id',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:500',
        ]);

        // مصادقة المستخدم والتأكد من أنه طالب
        $user = auth()->user();
        if (!$user || ($user->role ?? null) !== 'student') {
            return response()->json(['message' => 'Only students can submit ratings.'], 403);
        }

        // نتأكد أن السكن موجود ومفعل حتى يسمح بالتقييم
        $housing = Housing::find($validated['housing_id']);
        if (!$housing || $housing->status !== 'approved') {
            return response()->json(['message' => 'Housing not available for rating.'], 400);
        }

        // إنشاء تقييم جديد أو تحديث تقييم موجود لنفس الطالب ونفس السكن
        // نستخدم updateOrCreate لمنع تكرار تقييمات الطالب لنفس السكن
        $rating = Rating::updateOrCreate(
            [
                'student_id' => $user->id,
                'housing_id' => $housing->id,
            ],
            [
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]
        );

        // بعد حفظ التقييم، نُعيد حساب متوسط تقييم السكن ونخزّنه في عمود `rating` في جدول housings
        // هذا يحسّن أداء عمليات القراءة لأننا لا نحسب المتوسط في كل استعلام عرض
        $avg = Rating::where('housing_id', $housing->id)->avg('rating');
        $housing->rating = $avg ? round($avg, 1) : 0.0;
        $housing->save();

        return response()->json([
            'message' => 'Rating saved successfully.',
            'rating' => $rating,
            'housing_rating' => $housing->rating,
        ]);
    }
}