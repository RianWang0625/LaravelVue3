<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SubmissionThrottled
{
    public static function make(Request $request, array $headers, string $field, string $url): Response
    {
        $seconds = $headers['Retry-After'];
        $message = "提交次數過多，請於 {$seconds} 秒後再試。";

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 429, $headers);
        }

        return redirect()->to($url, 303, $headers)->withErrors([$field => $message]);
    }
}
