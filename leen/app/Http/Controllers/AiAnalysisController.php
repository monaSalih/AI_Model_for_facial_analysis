<?php

namespace App\Http\Controllers;

use App\Models\AiAnalysis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AiAnalysisController extends Controller
{
    public function index()
    {
        $analyses = AiAnalysis::latest()->get();
        return view('analyze', compact('analyses'));
    }

    public function analyze(Request $request)
    {
        $request->validate([
            'image' => 'nullable|image|max:5120', // 5MB max
            'camera_image' => 'nullable|string',
        ]);

        if (!$request->hasFile('image') && !$request->filled('camera_image')) {
            return back()->withErrors(['image' => 'Please upload an image or take a photo.']);
        }

        if ($request->hasFile('image')) {
            $path =$request->file('image')->store('devices', 'public');
        } else {
            $imageData = preg_replace('/^data:image\/\w+;base64,/', '', $request->camera_image);$fileName = 'devices/' . Str::uuid() . '.jpg';
            Storage::disk('public')->put($fileName, base64_decode($imageData));
            $path =$fileName;
        }

        $fullPath = Storage::disk('public')->path($path);$mimeType = mime_content_type($fullPath) ?: 'image/jpeg';$base64Image = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($fullPath));

     
        $modelName = 'Qwen/Qwen2.5-VL-7B-Instruct';$prompt = <<<PROMPT
Analyze this electronic device image for a recycling/trade-in system.
Return ONLY valid JSON with these exact keys (no markdown, no extra text):
- "detected_item": string (e.g., "Smartphone", "Laptop", "Keyboard", or "Unknown")
- "confidence": number between 0 and 100
- "detected_condition": must be one of "working", "damaged", "broken", "unknown"
- "suggested_points": integer (100 for working, 40 for damaged, 10 for broken, 0 for unknown)
- "recommendation": must be one of "approve", "reject", "review"
- "summary": short 1-2 sentence explanation of the device and visible damage.
PROMPT;

       $response = Http::withToken(env('HF_TOKEN'))
            ->withoutVerifying()
            ->timeout(60)
            ->post('https://router.huggingface.co/v1/chat/completions', [
                'model' => $modelName,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => $base64Image]],
                        ],
                    ],
                ],
                'response_format' => ['type' => 'json_object'],
                'max_tokens' => 300,
            ]);

        $rawResult =$response->json();
        $contentText =$rawResult['choices'][0]['message']['content'] ?? '{}';

        // Remove markdown ```json fences if the model adds them
        $cleanJson = trim(preg_replace('/^```(?:json)?|```$/m', '', $contentText));
        $aiData = json_decode($cleanJson, true) ?? [];

   
        $validConditions = ['working', 'damaged', 'broken', 'unknown'];
        $validRecommendations = ['approve', 'reject', 'review'];

        $condition = in_array(strtolower($aiData['detected_condition'] ?? ''), $validConditions)
            ? strtolower($aiData['detected_condition'])
            : 'unknown';

        $recommendation = in_array(strtolower($aiData['recommendation'] ?? ''), $validRecommendations)
            ? strtolower($aiData['recommendation'])
            : 'review';

        AiAnalysis::create([
            'img_path'           => $path,
            'detected_item'      => $aiData['detected_item'] ?? 'Unknown',
            'confidence'         => $aiData['confidence'] ?? 0,
            'detected_condition' => $condition,
            'suggested_points'   => (int) ($aiData['suggested_points'] ?? 0),
            'recommendation'     => $recommendation,
            'summary'            => $aiData['summary'] ?? 'No summary provided.',
            'raw_response'       => $rawResult,
            'model'              => $modelName,
        ]);

        return back()->with('success', 'Device analyzed successfully!');
    }
}