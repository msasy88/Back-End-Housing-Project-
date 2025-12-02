<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Housing;

class HousingController extends Controller
{
    /*
     * هذا الكنترولر مسؤول عن واجهات عرض السكنات للطلاب وللعامة.
     * الشرح العام:
     * - `index`: يعرض قائمة السكنات المعتمدة والمتاحة مع دعم بحث وتصفية.
     * - `show`: يعرض تفاصيل سكن واحد (مع الصور والمميزات وبيانات المالك) بالإضافة إلى التقييمات.
     * - `ratings`: يعيد التقييمات لسكن معين بشكل مجزأ (pagination) لغايات العرض فقط.
     *
     * ملاحظات أمنية/تصميمية:
     * - هذه المسارات عامة (لا تتطلب تسجيل دخول) لكي يتمكن أي زائر من تصفّح السكنات.
     * - العمليات الخاصة بالكتابة (حجز/تقديم طلب/إضافة تقييم) محمية في مكان آخر بمستوى المصادقة.
     */
    /**
     * [GET] عرض قائمة السكنات المعتمدة والمتاحة للعامة (مسار عام).
     * Route: /api/housings
     */
    public function index(Request $request)
    {
        // -------------------------
        // بناء استعلام السكنات: نريد فقط السكنات المعتمدة والمتاحة للعامة
        // - 'status' = 'approved' يعني أن المشرف/المدير قد وافق على نشر السكن
        // - 'is_available' true يعني أنه متوفر للحجز
        // نحمّل أيضاً العلاقات الضرورية (الصور والمميزات) لتقليل عدد الاستعلامات لاحقاً
        // -------------------------
        $query = Housing::where('status', 'approved')
                        ->where('is_available', true)
                        ->with(['images', 'features']); // تحميل الصور والمميزات

        // --- إضافة ميزة البحث والتصفية الأساسية ---
        
        // -------------------------
        // ميزة البحث: إذا مرّر المستخدم قيمة في المفتاح 'search' نبحث في الحقول 'name' و 'address'
        // نستخدم LIKE مع % للبحث بجزء من النص (contains)
        // -------------------------
        if ($request->filled('search')) {
            $searchTerm = '%'. $request->search. '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', $searchTerm)
                  ->orWhere('address', 'like', $searchTerm);
            });
        }
        
        // -------------------------
        // فلتر السعر: إن أراد المستخدم تحديد أقصى سعر، نطبق فلتر على الحقل 'price'
        // -------------------------
        if ($request->filled('price_max')) {
            $query->where('price', '<=', $request->price_max);
        }
        
        $query->orderByDesc('id'); 

        // ترتيب وتجزيء النتائج: نعرض 10 قطع في كل صفحة (pagination)
        // الاستجابة ستكون بصيغة JSON تحتوي على بيانات الصفحات (data, links, meta)
        $housings = $query->paginate(10); 

        return response()->json($housings);
    }

    /**
     * [GET] عرض تفاصيل سكن واحد للعامة.
     * Route: /api/housings/{housing}
     */
    public function show(Housing $housing)
    {
        // ---------------------------------------------
        // التحقق من صلاحية عرض السكن للعامة
        // - نعرض فقط السكنات المعتمدة والمتاحة
        // - إن لم ينطبق ذلك نعيد 404 لتجنب كشف تفاصيل سكن غير منشور
        // ---------------------------------------------
        if ($housing->status !== 'approved' || !$housing->is_available) {
            return response()->json(['message' => 'Housing not found or currently unavailable.'], 404);
        }
        
        // ---------------------------------------------
        // تحميل تفاصيل السكن:
        // - الصور (images) لعرض المعاينات
        // - المميزات (features) لعرض قائمة المزايا
        // - بيانات المالك بشكل مختصر (id, name)
        // ---------------------------------------------
        $housing->load([
            'images', 
            'features', 
            'owner:id,name',
        ]);

        // ---------------------------------------------
        // جلب التقييمات (Ratings) المرتبطة بهذا السكن بصيغة مجزأة
        // - نحمّل بيانات الطالب لكل تقييم (id و name) لعرض اسم المقيّم
        // - نرتّب آخر التقييمات أولاً
        // - هذا يمنع تحميل كل التقييمات دفعة واحدة للمساهمة في أداء الواجهة
        // ---------------------------------------------
        $ratings = $housing->ratings()->with('student:id,name')->latest()->paginate(10);

        // نُرجع كائنًا يحتوي تفاصيل السكن والتقييمات بشكل منفصل لتسهيل الاستخدام في الواجهة
        return response()->json([
            'housing' => $housing,
            'ratings' => $ratings,
        ]);
    }

    /**
     * [GET] عرض تقييمات سكن معين (عام، مجزأ)
     * Route: /api/housings/{housing}/ratings
     */
    public function ratings(Housing $housing)
    {
        // نفس التحقق كما في show: نسمح فقط بعرض التقييمات للسكنات المنشورة والمتاحة
        if ($housing->status !== 'approved' || !$housing->is_available) {
            return response()->json(['message' => 'Housing not found or currently unavailable.'], 404);
        }

        // إرجاع التقييمات مجزأة مع بيانات المقيّم (الطالب)
        // الواجهة يمكنها طلب صفحات مختلفة عن طريق query param `page`
        $ratings = $housing->ratings()->with('student:id,name')->latest()->paginate(10);
        return response()->json($ratings);
    }
}
