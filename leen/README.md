Electronic Device Condition Predictor (Laravel + Hugging Face)
A complete, beginner-friendly guide to building an electronic device image analyzer in Laravel using the Hugging Face Cloud Vision API (`Qwen/Qwen2.5-VL-7B-Instruct`), supporting both file uploads and live webcam capture without requiring local AI model installations.
---
1. Prerequisites & Hugging Face Setup
Create a Free Hugging Face Account: Sign up or log in at huggingface.co.
Generate an Inference Access Token:
Go to Settings → Access Tokens and click Create new token.
Select Fine-grained token type.
Enter a token name (e.g., `image_analysis`).
Under Presets, select ⚡ Inference (automatically enables Make calls to Inference Providers and Make calls to Inference Endpoints).
Click Create token and copy the generated token (`hf_...`).
Configure Laravel Environment (`.env`):
Add your database credentials and Hugging Face token to `.env`:
```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=img_analysis
   DB_USERNAME=root
   DB_PASSWORD=

   HF_TOKEN=hf_your_copied_token_here
   ```
Clear the config cache so Laravel loads the new key:
```bash
   php artisan config:clear
   ```
---
2. Database Migration & Storage Setup
Link Public Storage:
Allow uploaded and webcam-captured images stored in `storage/app/public` to be accessible from the browser:
```bash
   php artisan storage:link
   ```
Create Model, Migration, and Controller:
```bash
   php artisan make:model AiAnalysis -mc
   ```
Define the Migration Schema (`database/migrations/xxxx_create_ai_analyses_table.php`):
```php
   <?php

   use Illuminate\Database\Migrations\Migration;
   use Illuminate\Database\Schema\Blueprint;
   use Illuminate\Support\Facades\Schema;

   return new class extends Migration
   {
       public function up(): void
       {
           Schema::create('ai_analyses', function (Blueprint $table) {
               $table->id();
               $table->string('img_path')->unique();
               $table->string('detected_item')->nullable();
               $table->decimal('confidence', 5, 2)->nullable();
               $table->enum('detected_condition', ['working', 'damaged', 'broken', 'unknown'])->default('unknown');
               $table->unsignedInteger('suggested_points')->default(0);
               $table->enum('recommendation', ['approve', 'reject', 'review'])->default('review');
               $table->text('summary')->nullable();
               $table->json('raw_response')->nullable();
               $table->string('model')->nullable();
               $table->timestamps();
           });
       }

       public function down(): void
       {
           Schema::dropIfExists('ai_analyses');
       }
   };
   ```
Run the Migration:
```bash
   php artisan migrate
   ```
---
3. Eloquent Model (`app/Models/AiAnalysis.php`)
Configure `$fillable` fields and cast `raw_response` as an array so Laravel automatically handles JSON encoding/decoding:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAnalysis extends Model
{
    protected $fillable = [
        'img_path',
        'detected_item',
        'confidence',
        'detected_condition',
        'suggested_points',
        'recommendation',
        'summary',
        'raw_response',
        'model',
    ];

    protected $casts = [
        'raw_response' => 'array',
    ];
}
```
---
4. Routes (`routes/web.php`)
Register the index route (to display the form and analysis history) and the POST route (to process images and call the AI):
```php
<?php

use App\Http\Controllers\AiAnalysisController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AiAnalysisController::class, 'index'])->name('analysis.index');
Route::post('/analyze', [AiAnalysisController::class, 'analyze'])->name('analysis.store');
```
---
5. Controller (`app/Http/Controllers/AiAnalysisController.php`)
Handles both standard file uploads and Base64 webcam captures, stores the image in `storage/app/public/devices`, calls Hugging Face's OpenAI-compatible router endpoint (`withoutVerifying()` avoids local Windows/XAMPP SSL certificate issues without modifying `php.ini`), validates enum values, and saves the result to MySQL:
```php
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

        // 1. Save Image to Storage & Get Path
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('devices', 'public');
        } else {
            $imageData = preg_replace('/^data:image\/\w+;base64,/', '', $request->camera_image);
            $fileName = 'devices/' . Str::uuid() . '.jpg';
            Storage::disk('public')->put($fileName, base64_decode($imageData));
            $path = $fileName;
        }

        // 2. Convert saved image to Base64 data URL
        $fullPath = Storage::disk('public')->path($path);
        $mimeType = mime_content_type($fullPath) ?: 'image/jpeg';
        $base64Image = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($fullPath));

        // 3. Prompt & Vision Model on Hugging Face
        $modelName = 'Qwen/Qwen2.5-VL-7B-Instruct';
        $prompt = <<<PROMPT
Analyze this electronic device image for a recycling/trade-in system.
Return ONLY valid JSON with these exact keys (no markdown, no extra text):
- "detected_item": string (e.g., "Smartphone", "Laptop", "Keyboard", or "Unknown")
- "confidence": number between 0 and 100
- "detected_condition": must be one of "working", "damaged", "broken", "unknown"
- "suggested_points": integer (100 for working, 40 for damaged, 10 for broken, 0 for unknown)
- "recommendation": must be one of "approve", "reject", "review"
- "summary": short 1-2 sentence explanation of the device and visible damage.
PROMPT;

        // 4. Send request to Hugging Face Cloud API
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

        if ($response->failed()) {
            return back()->withErrors(['ai' => 'Hugging Face API error: ' . $response->body()]);
        }

        $rawResult = $response->json();
        $contentText = $rawResult['choices'][0]['message']['content'] ?? '{}';

        // Remove markdown ```json fences if the model adds them
        $cleanJson = trim(preg_replace('/^```(?:json)?|```$/m', '', $contentText));
        $aiData = json_decode($cleanJson, true) ?? [];

        // 5. Validate Enum values safely before saving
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
```
---
6. Blade View (`resources/views/analyze.blade.php`)
Provides the upload form, HTML5 webcam capture script, and results table:
```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Electronic Device AI Scanner</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light p-4">
<div class="container">
    <h2 class="mb-4">Electronic Device Situation Predictor</h2>

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card p-4 mb-4">
        <form action="{{ route('analysis.store') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <!-- Option 1: Upload File -->
            <div class="mb-3">
                <label class="form-label fw-bold">Option 1: Upload Device Image</label>
                <input type="file" name="image" class="form-control" accept="image/*">
            </div>

            <hr>

            <!-- Option 2: Live Camera -->
            <div class="mb-3">
                <label class="form-label fw-bold d-block">Option 2: Take Live Photo</label>
                <button type="button" id="startCamera" class="btn btn-secondary btn-sm mb-2">Open Camera</button>
                <button type="button" id="captureBtn" class="btn btn-warning btn-sm mb-2 d-none">Capture Photo</button>
                
                <div>
                    <video id="video" width="320" height="240" autoplay class="d-none border rounded"></video>
                    <canvas id="canvas" width="320" height="240" class="d-none border rounded"></canvas>
                </div>
                <input type="hidden" name="camera_image" id="cameraImageInput">
            </div>

            <button type="submit" class="btn btn-primary">Analyze Device</button>
        </form>
    </div>

    <!-- Results Table -->
    <h4>Analysis History</h4>
    <table class="table table-bordered bg-white align-middle">
        <thead>
            <tr>
                <th>Image</th>
                <th>Item</th>
                <th>Condition</th>
                <th>Confidence</th>
                <th>Points</th>
                <th>Recommendation</th>
                <th>Summary</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($analyses as $item)
                <tr>
                    <td><img src="{{ asset('storage/' . $item->img_path) }}" width="80" class="rounded"></td>
                    <td>{{ $item->detected_item }}</td>
                    <td><span class="badge bg-info text-dark">{{ $item->detected_condition }}</span></td>
                    <td>{{ $item->confidence }}%</td>
                    <td>{{ $item->suggested_points }}</td>
                    <td><strong>{{ strtoupper($item->recommendation) }}</strong></td>
                    <td>{{ $item->summary }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<script>
    const startBtn = document.getElementById('startCamera');
    const captureBtn = document.getElementById('captureBtn');
    const video = document.getElementById('video');
    const canvas = document.getElementById('canvas');
    const cameraInput = document.getElementById('cameraImageInput');

    startBtn.addEventListener('click', async () => {
        const stream = await navigator.mediaDevices.getUserMedia({ video: true });
        video.srcObject = stream;
        video.classList.remove('d-none');
        captureBtn.classList.remove('d-none');
    });

    captureBtn.addEventListener('click', () => {
        const context = canvas.getContext('2d');
        context.drawImage(video, 0, 0, 320, 240);
        cameraInput.value = canvas.toDataURL('image/jpeg');
        
        canvas.classList.remove('d-none');
        video.classList.add('d-none');
    });
</script>
</body>
</html>
```
---
7. Quick Troubleshooting Reference
Error Message	Cause & Fix
`Table 'img_analysis.ai_analyses' doesn't exist`	Run `php artisan migrate` after ensuring MySQL is started in XAMPP.
`cURL error 60: SSL certificate problem`	Local XAMPP PHP lacks a CA certificate bundle. Keep `->withoutVerifying()` on the `Http` request in local development.
`ParseError` near `PROMPT;`	Ensure the closing `PROMPT;` line has zero spaces or tabs before it.
Uploaded images show broken thumbnails	Run `php artisan storage:link` to create the `public/storage` symlink.
