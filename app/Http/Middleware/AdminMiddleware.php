<?php

namespace App\Http\Middleware; // <-- تأكد أن هذا السطر موجود وصحيح


use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // التحقق من أن المستخدم مسجل الدخول وأن دوره 'admin'
        // هذا الميدل وير يُستخدم لحماية المسارات المخصصة للمدير العام فقط
        if ($request->user() && $request->user()->role === 'admin') {
            return $next($request);
        }

        // إذا لم يكن المستخدم مديرًا، نعيد استجابة برمز 403 ورسالة توضيحية
        return response()->json([
            'message' => 'Unauthorized. Admin access required.'
        ], 403);
    }
}