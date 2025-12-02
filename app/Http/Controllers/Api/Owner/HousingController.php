<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Housing; 
use App\Models\Registration; 
use Illuminate\Support\Facades\Storage;

class HousingController extends Controller
{
    /*
    هذا الكنترولر مخصص لوظائف المالك (Owner) المتعلقة بإدارة السكنات
    - إنشاء سكن جديد (store)
    - عرض جميع سكنات المالك (index)
    - عرض سكن واحد مع تفاصيله (show)
    - تحديث سكن (update)
    - حذف سكن (destroy)
    - إدارة طلبات التسجيل المعلقة على سكنات المالك (getPendingRegistrations)
    - قبول/رفض طلب تسجيل (acceptRegistration, rejectRegistration)

    الملاحظات العامة:
    - جميع الدوال هنا مفترضة أن تُستدعى من قبل مستخدم مسجل كـ `owner` وتم التحقق من ذلك عبر الـ middleware المناسب.
    - عمليات رفع الصور تحفظ الملفات في الـ disk `public` وتخزن المسار في جدول `housing_images`.
    - عند حذف أو استبدال الصور نحاول حذف الملفات الفعلية من التخزين لمنع تراكم الملفات غير المستخدمة.
    */
    /**
     * [POST] إضافة سكن جديد (يتضمن المميزات والصور).
     */
    public function store(Request $request)
    {
        // ---------------------------------------------
        // فحص البيانات الواردة من الطلب (Validation)
        //  - نتأكد من وجود الحقول الأساسية مثل الاسم، العنوان، السعر
        //  - نتحقق من صحة المصفوفات للميزات والصور ونقيّد عدد الصور
        // ---------------------------------------------
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'features' => 'nullable|array', 
            'images' => 'required|array|min:1|max:5', 
            'images.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048', 
        ]);

        try {
            // نبدأ معاملة قاعدة بيانات لضمان الاتساق: إذا فشل أي جزء نعود عن كل التغييرات
            // هذا يحمي من حالات حيث تُرفع الصور لكن تفشل عملية حفظ السجل
            DB::beginTransaction();
            
            $housing = Housing::create([
                'owner_id' => auth()->id(), 
                'name' => $validated['name'],
                'address' => $validated['address'],
                'description' => $validated['description'],
                'price' => $validated['price'],
                'status' => 'pending', 
                'is_available' => true,
            ]);

            // حفظ المميزات (features) إذا قدمها المالك
            // نقوم بتحويل مصفوفة أسماء المميزات إلى مصفوفة من السجلات ثم ننشئها دفعة واحدة
            if (!empty($validated['features'])) {
                $housingFeatures = [];
                foreach ($validated['features'] as $featureName) {
                    $housingFeatures[] = ['name' => $featureName];
                }
                $housing->features()->createMany($housingFeatures);
            }

            $uploadedImages = [];
            // رفع الصور إلى الـ disk المخصص (public)
            // - نحسب مسار التخزين لكل صورة ونخزنه في جدول الصور المرتبطة بالسكن
            // - نوسم الصورة الأولى كـ `is_main` لتكون الصورة الرئيسية
            // ملاحظة: يجب تشغيل `php artisan storage:link` لعرض الصور عبر الويب
            foreach ($request->file('images') as $index => $imageFile) {
                $path = $imageFile->store('housing_images', 'public');
                
                $uploadedImages[] = [
                    'image_path' => $path,
                    'is_main' => ($index === 0) 
                ];
            }
            $housing->images()->createMany($uploadedImages);

            DB::commit();

            return response()->json([
                'message' => 'Housing created successfully. Awaiting admin approval.',
                'housing' => $housing->load(['features', 'images'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error creating housing.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * [GET] عرض كل السكنات الخاصة بالمالك الحالي
     * Route: /api/owner/housings
     */
    public function index()
    {
        $ownerId = auth()->id();

        // جلب كل السكنات التي يملكها المستخدم المصادق عليه حالياً
        // نحمّل الصور والمميزات لكل سكن لتسهيل عرضها في الواجهة الأمامية
        $housings = Housing::where('owner_id', $ownerId)
            ->with(['images', 'features'])
            ->orderByDesc('id')
            ->get();

        return response()->json($housings);
    }

    /**
     * [GET] عرض سكن واحد للمالك
     */
    public function show(Housing $housing)
    {
        // تأكد أن السكن يعود لهذا المالك
        if ($housing->owner_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        // تحميل العلاقات الضرورية لعرض تفاصيل السكن
        // نحمّل الصور، المميزات، والطلبات المرتبطة بهذا السكن حتى يتمكن المالك من مراجعتها
        $housing->load(['images', 'features', 'registrations']);
        return response()->json($housing);
    }

    /**
     * [PUT/PATCH] تحديث سكن للمالك
     */
    public function update(Request $request, Housing $housing)
    {
        if ($housing->owner_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'address' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'sometimes|required|numeric|min:0',
            'is_available' => 'sometimes|boolean',
            'features' => 'nullable|array',
            'images' => 'nullable|array',
            'images.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        // ---------------------------------------------
        // تحديث الحقول الأساسية للسكن
        // نستخدم array_filter لتجنب تعيين قيم null على الحقول غير المرسلة
        // ---------------------------------------------
        $housing->fill(array_filter([
            'name' => $validated['name'] ?? null,
            'address' => $validated['address'] ?? null,
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'] ?? null,
            'is_available' => array_key_exists('is_available', $validated) ? $validated['is_available'] : $housing->is_available,
        ]));
        $housing->save();

        // ---------------------------------------------
        // تحديث المميزات (features)
        // - إذا أرسل المالك مجموعة مميزات جديدة نُحذف القديم وننشئ الجديد كاملًا
        // - هذا سلوك مبسط; إن أردت تحديثًا جزئيًا يمكن تغييره لاحقًا
        // ---------------------------------------------
        if (!empty($validated['features'])) {
            // حذف القديم وإنشاء الجديد
            $housing->features()->delete();
            $featuresPayload = array_map(fn($name) => ['name' => $name], $validated['features']);
            $housing->features()->createMany($featuresPayload);
        }

        // ---------------------------------------------
        // استبدال الصور (إن أرسل المالك صورًا جديدة)
        // السلوك الحالي: نحذف كل الصور القديمة من التخزين ونستبدلها بالصور الجديدة
        // ملاحظة: هذا يضمن الاتساق بين ملفات التخزين وسجلات DB لكن يعني فقدان الصور القديمة
        // ---------------------------------------------
        if ($request->hasFile('images')) {
            // حذف الملفات القديمة من التخزين
            foreach ($housing->images as $img) {
                if ($img->image_path && Storage::disk('public')->exists($img->image_path)) {
                    Storage::disk('public')->delete($img->image_path);
                }
            }
            // حذف السجلات
            $housing->images()->delete();

            // رفع الصور الجديدة
            $uploadedImages = [];
            foreach ($request->file('images') as $index => $imageFile) {
                $path = $imageFile->store('housing_images', 'public');
                $uploadedImages[] = [
                    'image_path' => $path,
                    'is_main' => ($index === 0)
                ];
            }
            $housing->images()->createMany($uploadedImages);
        }

        return response()->json([
            'message' => 'Housing updated successfully.',
            'housing' => $housing->load(['images', 'features'])
        ]);
    }

    /**
     * [DELETE] حذف سكن
     */
    public function destroy(Housing $housing)
    {
        if ($housing->owner_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        // ---------------------------------------------
        // حذف السكن:
        // 1) حذف الملفات الفعلية للصور من الـ storage (إن وجدت)
        // 2) حذف سجل السكن نفسه؛ علاقات الصور والمميزات محمية بواسطة foreign key مع onDelete cascade
        // ---------------------------------------------
        // حذف الصور من التخزين
        foreach ($housing->images as $img) {
            if ($img->image_path && Storage::disk('public')->exists($img->image_path)) {
                Storage::disk('public')->delete($img->image_path);
            }
        }

        // حذف السجل الأساسي للسكن (cascade تحذف العلاقات المرتبطة)
        $housing->delete(); // سيحذف الميزات والصور بواسطة cascade

        return response()->json(['message' => 'Housing deleted successfully.']);
    }
    
    /**
     * [GET] عرض قائمة طلبات التسجيل المعلقة لسكنات المالك.
     */
    public function getPendingRegistrations()
    {
        // **هذا الكود يعتمد على وجود العلاقة housings() في موديل User.php**
        $owner = auth()->user();
        
        // جلب IDs السكنات
        $housingIds = $owner->housings->pluck('id'); 

        // إذا لم تكن هناك سكنات لهذا المالك فلن تكون هناك طلبات معلقة
        // نُعيد مصفوفة فارغة لتجنب عمليات غير ضرورية على قاعدة البيانات
        // إذا كانت المجموعة فارغة، نرجع استجابة فارغة مباشرة (حماية ضد المالك الذي لم يضف سكناً)
        if ($housingIds->isEmpty()) {
            return response()->json([], 200); 
        }

        // جلب الطلبات المعلقة
        $pendingRegistrations = Registration::whereIn('housing_id', $housingIds)
            ->where('status', 'pending')
            ->with(['student:id,name,email', 'housing:id,name'])
            ->latest()
            ->get();

        return response()->json($pendingRegistrations);
    }

    /**
     * [POST] الموافقة على طلب تسجيل طالبة.
     */
    public function acceptRegistration(Registration $registration)
    {
        // التأكد من أن الطلب ما زال في حالة انتظار وأن المالك الحالي هو صاحب السكن
        if ($registration->status !== 'pending' || $registration->housing->owner_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized or request already processed.'], 400);
        }

        // تغيير حالة الطلب إلى 'accepted' وتسجيل وقت القبول
        $registration->status = 'accepted';
        $registration->accepted_at = now();
        $registration->save();

        // نعيد الطلب مع بيانات الطالبة والسكن لكي تعرض الواجهة نتائج التحديث
        return response()->json([
            'message' => 'Registration request accepted successfully.',
            'registration' => $registration->load(['student', 'housing'])
        ]);
    }

    /**
     * [POST] رفض طلب تسجيل طالبة.
     */
    public function rejectRegistration(Registration $registration)
    {
        if ($registration->status !== 'pending' || $registration->housing->owner_id !== auth()->id()) {
            return response()->json(['message' => 'Cannot process this request or unauthorized.'], 400);
        }

        $registration->status = 'rejected';
        $registration->save();

        return response()->json([
            'message' => 'Registration request rejected successfully.',
            'registration' => $registration
        ]);
    }
}