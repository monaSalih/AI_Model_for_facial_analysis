Laravel Interview Recordings & AI Facial Expression Analysis

This guide documents the final working implementation of the Interview Recordings Admin Dashboard with automatic background AI Facial Expression Analysis (`trpakov/vit-face-expression`), built with Laravel, MySQL, Bootstrap 5, and Python (`imageio[pyav]` + `transformers`).
---
1. Environment & Dependencies Setup
PHP & Laravel Setup
Start the local Laravel server with increased upload limits (to support up to 3-minute `.webm` recordings without modifying `php.ini`):
```powershell
   php -d upload_max_filesize=120M -d post_max_size=120M artisan serve
   ```
Create the public storage link once so recorded videos are accessible in the browser:
```powershell
   php artisan storage:link
   ```
Ensure `.env` uses the database queue driver:
```env
   QUEUE_CONNECTION=database
   ```
Python Setup
Install the required Python libraries (`imageio[pyav]` is used instead of OpenCV to cleanly decode `.webm` video streams on Windows/Python 3.14):
```powershell
pip install transformers torch pillow "imageio[pyav]"
```
---
2. Database Schema & Migrations
`interview_recordings` Table
Stores uploaded video paths (`storage_key`), processing status (`pending`, `processing`, `completed`, `failed`), duration, and byte size.
`interview_reports` Table (One-to-Many Relationship)
Each recording can have multiple AI evaluation reports (the automatic initial run plus any manual admin re-runs).
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interview_reports', function (Blueprint $table) {
            $table->foreignId('recording_id')
                  ->after('id')
                  ->constrained('interview_recordings')
                  ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('interview_reports', function (Blueprint $table) {
            $table->dropForeign(['recording_id']);
            $table->dropColumn('recording_id');
        });
    }
};
```
Run migrations:
```powershell
php artisan migrate
```
---
3. Eloquent Models
`app/Models/interview_recordings.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class interview_recordings extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'storage_key',
        'status',
        'duration_seconds',
        'size_bytes',
        'expires_at',
    ];

    public function reports()
    {
        return $this->hasMany(interview_reports::class, 'recording_id')->latest();
    }
}
```
`app/Models/interview_reports.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class interview_reports extends Model
{
    use HasFactory;

    protected $fillable = [
        'recording_id',
        'overall_score',
        'content_score',
        'voice_score',
        'facial_score',
        'summary',
        'strengths',
        'improvement_areas',
        'practice_actions',
        'ai_meta',
    ];

    protected $casts = [
        'strengths' => 'array',
        'improvement_areas' => 'array',
        'practice_actions' => 'array',
        'ai_meta' => 'array',
    ];

    public function recording()
    {
        return $this->belongsTo(interview_recordings::class, 'recording_id');
    }
}
```
---
4. Python Facial Expression Script
`scripts/analyze_facial.py`
Samples 1 frame every 3 seconds using `imageio.v3` (`pyav` plugin), center-crops the speaker's face, runs batch classification with `trpakov/vit-face-expression`, and outputs structured JSON.
```python
import os
os.environ["HF_HUB_DISABLE_PROGRESS_BARS"] = "1"
os.environ["HF_HUB_DISABLE_SYMLINKS_WARNING"] = "1"
os.environ["TRANSFORMERS_VERBOSITY"] = "error"

import sys
import json
import imageio.v3 as iio
from PIL import Image
from transformers import pipeline

video_path = sys.argv[1]
if not os.path.exists(video_path):
    print(json.dumps({"error": f"Video file not found: {video_path}"}))
    sys.exit(1)

meta = iio.immeta(video_path, plugin="pyav")
fps = float(meta.get("fps") or 30.0)
if fps <= 0 or fps > 120:
    fps = 30.0

step = max(1, int(round(fps * 3)))  # Sample 1 frame every 3 seconds
face_crops = []
timestamps = []

for idx, frame in enumerate(iio.imiter(video_path, plugin="pyav")):
    if idx % step == 0:
        h, w, _ = frame.shape
        y1, y2 = int(h * 0.1), int(h * 0.9)
        x1, x2 = int(w * 0.2), int(w * 0.8)
        cropped = frame[y1:y2, x1:x2]

        face_crops.append(Image.fromarray(cropped))
        timestamps.append(int(round(idx / fps)))

timeline = []
positive_emotions = {"happy", "neutral", "surprise"}
positive_count = 0

if face_crops:
    classifier = pipeline("image-classification", model="trpakov/vit-face-expression", device=-1)
    predictions = classifier(face_crops, batch_size=16, top_k=1)

    for second, pred in zip(timestamps, predictions):
        top = pred[0] if isinstance(pred, list) else pred
        label = top["label"].lower()
        if label in positive_emotions:
            positive_count += 1

        timeline.append({
            "second": second,
            "emotion": label,
            "confidence": round(top["score"], 4)
        })

total_detected = len(timeline)
facial_score = round((positive_count / total_detected) * 100, 2) if total_detected > 0 else 50.0

output = {
    "facial_score": facial_score,
    "summary": f"Detected facial expressions across {total_detected} sampled intervals.",
    "strengths": ["Maintained visible camera presence"] if total_detected > 0 else ["Video uploaded successfully"],
    "improvement_areas": ["Maintain more relaxed and positive facial expressions"] if facial_score < 70 else ["Keep consistent eye contact"],
    "practice_actions": ["Practice answering in front of a mirror or webcam for 2 minutes daily"],
    "ai_meta": {
        "model": "trpakov/vit-face-expression",
        "sampled_frames": total_detected,
        "timeline": timeline
    }
}

print(json.dumps(output))
```
---
5. Background Queue Job
`app/Jobs/AnalyzeRecordingJob.php`
Runs the Python script asynchronously using the full Python executable path and stores the resulting scores and timeline in `interview_reports`.
```php
<?php

namespace App\Jobs;

use App\Models\interview_recordings;
use App\Models\interview_reports;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class AnalyzeRecordingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public function __construct(public interview_recordings $recording) {}

    public function handle(): void
    {
        $this->recording->update(['status' => 'processing']);

        $videoPath = storage_path('app/public/' . $this->recording->storage_key);
        $scriptPath = base_path('scripts/analyze_facial.py');
        $pythonBin = 'C:\Users\muna.abeisat\AppData\Local\Programs\Python\Python314\python.exe';

        $process = new Process([$pythonBin, $scriptPath, $videoPath], base_path(), [
            'SYSTEMROOT' => getenv('SYSTEMROOT') ?: 'C:\Windows',
            'PATH' => getenv('PATH'),
            'USERPROFILE' => getenv('USERPROFILE'),
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'HF_HOME' => storage_path('app/hf_cache'),
            'HF_HUB_DISABLE_PROGRESS_BARS' => '1',
        ]);
        $process->setTimeout(600);
        $process->run();

        if (!$process->isSuccessful()) {
            Log::error('Facial analysis failed', [
                'exit_code' => $process->getExitCode(),
                'stderr' => $process->getErrorOutput(),
                'stdout' => $process->getOutput(),
            ]);
            $this->recording->update(['status' => 'failed']);
            return;
        }

        $result = json_decode(trim($process->getOutput()), true);

        if (!$result || isset($result['error'])) {
            Log::error('Facial analysis invalid output', ['output' => $process->getOutput()]);
            $this->recording->update(['status' => 'failed']);
            return;
        }

        $facialScore = $result['facial_score'] ?? 0;

        interview_reports::create([
            'recording_id' => $this->recording->id,
            'overall_score' => $facialScore,
            'content_score' => null,
            'voice_score' => null,
            'facial_score' => $facialScore,
            'summary' => $result['summary'] ?? 'Facial analysis completed.',
            'strengths' => $result['strengths'] ?? [],
            'improvement_areas' => $result['improvement_areas'] ?? [],
            'practice_actions' => $result['practice_actions'] ?? [],
            'ai_meta' => $result['ai_meta'] ?? [],
        ]);

        $this->recording->update(['status' => 'completed']);
    }
}
```
---
6. Routes & Controller
`routes/web.php`
```php
<?php

use App\Http\Controllers\InterviewRecordingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [InterviewRecordingsController::class, 'index'])->name('recordings.index');
Route::get('/recordings/create', [InterviewRecordingsController::class, 'create'])->name('recordings.create');
Route::post('/recordings', [InterviewRecordingsController::class, 'store'])->name('recordings.store');

Route::post('/recordings/{recording}/analyze', [InterviewRecordingsController::class, 'analyze'])->name('recordings.analyze');
Route::get('/recordings/{recording}/reports', [InterviewRecordingsController::class, 'reports'])->name('recordings.reports');
```
`app/Http/Controllers/InterviewRecordingsController.php`
```php
<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeRecordingJob;
use App\Models\interview_recordings;
use Illuminate\Http\Request;

class InterviewRecordingsController extends Controller
{
    public function index()
    {
        $recordings = interview_recordings::withCount('reports')->latest()->get();
        return view('admin.index', compact('recordings'));
    }

    public function create()
    {
        return view('recordings.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'video' => 'required|file|max:102400',
            'duration_seconds' => 'nullable|integer',
        ]);

        $file = $request->file('video');
        $path = $file->store('recordings', 'public');

        $recording = interview_recordings::create([
            'storage_key' => $path,
            'status' => 'pending',
            'duration_seconds' => $request->duration_seconds,
            'size_bytes' => $file->getSize(),
        ]);

        AnalyzeRecordingJob::dispatch($recording);

        return response()->json([
            'message' => 'Recording saved and queued for automatic AI analysis.',
            'data' => $recording,
        ], 201);
    }

    public function analyze(interview_recordings $recording)
    {
        $recording->update(['status' => 'pending']);
        AnalyzeRecordingJob::dispatch($recording);

        return back()->with('success', 'AI facial expression analysis has been queued.');
    }

    public function reports(interview_recordings $recording)
    {
        $reports = $recording->reports;
        return view('admin.reports', compact('recording', 'reports'));
    }
}
```
---
7. Blade Views (Bootstrap 5)
`resources/views/admin/index.blade.php` (Dashboard List)
```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interview Recordings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Interview Recordings</h2>
        <a href="{{ route('recordings.create') }}" class="btn btn-primary">+ New Recording</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Storage Key</th>
                            <th>Status</th>
                            <th>Duration (s)</th>
                            <th>Size (Bytes)</th>
                            <th>Reports</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recordings as $recording)
                            <tr>
                                <td>{{ $recording->id }}</td>
                                <td>{{ $recording->storage_key }}</td>
                                <td>
                                    <span class="badge bg-{{ $recording->status === 'completed' ? 'success' : ($recording->status === 'failed' ? 'danger' : 'warning text-dark') }}">
                                        {{ ucfirst($recording->status) }}
                                    </span>
                                </td>
                                <td>{{ $recording->duration_seconds }}</td>
                                <td>{{ $recording->size_bytes }}</td>
                                <td>
                                    <a href="{{ route('recordings.reports', $recording->id) }}" class="btn btn-sm btn-info text-white">
                                        View Reports ({{ $recording->reports_count }})
                                    </a>
                                </td>
                                <td>{{ $recording->created_at }}</td>
                                <td>
                                    <form action="{{ route('recordings.analyze', $recording->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-dark">Run AI Analysis</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">No recordings found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

</body>
</html>
```
`resources/views/recordings/create.blade.php` (3-Minute Webcam Recorder)
```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Record Interview (Max 3 Minutes)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Record Interview Video</h2>
        <a href="{{ route('recordings.index') }}" class="btn btn-outline-secondary">Back to Recordings</a>
    </div>

    <div class="card shadow-sm mx-auto" style="max-width: 720px;">
        <div class="card-body text-center">
            <div class="mb-3">
                <span id="timer" class="badge bg-dark fs-5">03:00</span>
            </div>

            <video id="preview" class="w-100 rounded bg-dark mb-3" autoplay muted playsinline style="max-height: 400px;"></video>

            <div class="d-flex justify-content-center gap-2">
                <button id="startBtn" class="btn btn-danger">Start Recording</button>
                <button id="stopBtn" class="btn btn-secondary" disabled>Stop</button>
                <button id="uploadBtn" class="btn btn-success" disabled>Save Recording</button>
            </div>

            <div id="statusMsg" class="mt-3 text-muted small"></div>
        </div>
    </div>
</div>

<script>
    const MAX_SECONDS = 180; // 3 minutes
    let mediaRecorder;
    let recordedChunks = [];
    let stream;
    let countdownInterval;
    let remainingSeconds = MAX_SECONDS;

    const preview = document.getElementById('preview');
    const timerDisplay = document.getElementById('timer');
    const startBtn = document.getElementById('startBtn');
    const stopBtn = document.getElementById('stopBtn');
    const uploadBtn = document.getElementById('uploadBtn');
    const statusMsg = document.getElementById('statusMsg');

    async function initCamera() {
        stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
        preview.srcObject = stream;
    }

    function formatTime(sec) {
        const m = String(Math.floor(sec / 60)).padStart(2, '0');
        const s = String(sec % 60).padStart(2, '0');
        return `${m}:${s}`;
    }

    startBtn.addEventListener('click', () => {
        recordedChunks = [];
        remainingSeconds = MAX_SECONDS;
        timerDisplay.textContent = formatTime(remainingSeconds);

        mediaRecorder = new MediaRecorder(stream, { mimeType: 'video/webm' });

        mediaRecorder.ondataavailable = (e) => {
            if (e.data.size > 0) recordedChunks.push(e.data);
        };

        mediaRecorder.onstop = () => {
            clearInterval(countdownInterval);
            const blob = new Blob(recordedChunks, { type: 'video/webm' });
            preview.srcObject = null;
            preview.src = URL.createObjectURL(blob);
            preview.muted = false;
            preview.controls = true;

            startBtn.disabled = false;
            stopBtn.disabled = true;
            uploadBtn.disabled = false;
            statusMsg.textContent = 'Recording finished. Click "Save Recording" to upload.';
        };

        mediaRecorder.start();
        startBtn.disabled = true;
        stopBtn.disabled = false;
        uploadBtn.disabled = true;
        statusMsg.textContent = 'Recording in progress...';

        countdownInterval = setInterval(() => {
            remainingSeconds--;
            timerDisplay.textContent = formatTime(remainingSeconds);

            if (remainingSeconds <= 0) {
                mediaRecorder.stop();
            }
        }, 1000);
    });

    stopBtn.addEventListener('click', () => {
        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }
    });

    uploadBtn.addEventListener('click', async () => {
        const blob = new Blob(recordedChunks, { type: 'video/webm' });
        const formData = new FormData();
        formData.append('video', blob, 'recording.webm');
        formData.append('duration_seconds', MAX_SECONDS - remainingSeconds);

        uploadBtn.disabled = true;
        statusMsg.textContent = 'Uploading...';

        const response = await fetch("{{ route('recordings.store') }}", {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json'
            },
            body: formData
        });

        if (response.ok) {
            window.location.href = "{{ route('recordings.index') }}";
        } else {
            const text = await response.text();
            statusMsg.textContent = `Upload failed (${response.status}): ${text.slice(0, 150)}`;
            uploadBtn.disabled = false;
        }
    });

    initCamera();
</script>

</body>
</html>
```
`resources/views/admin/reports.blade.php` (AI Evaluation Reports Viewer)
```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Evaluation Reports - Recording #{{ $recording->id }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">AI Reports for Recording #{{ $recording->id }}</h2>
        <div class="d-flex gap-2">
            <form action="{{ route('recordings.analyze', $recording->id) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-dark">Re-run AI Analysis</button>
            </form>
            <a href="{{ route('recordings.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-body text-center">
            <video src="{{ asset('storage/' . $recording->storage_key) }}" controls class="rounded w-100" style="max-height: 360px;"></video>
        </div>
    </div>

    @forelse($reports as $report)
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-dark text-white d-flex justify-content-between">
                <span>Evaluation #{{ $report->id }}</span>
                <small>{{ $report->created_at->format('Y-m-d H:i') }}</small>
            </div>
            <div class="card-body">
                <div class="row text-center mb-3">
                    <div class="col-md-3">
                        <div class="border rounded p-2">
                            <small class="text-muted d-block">Overall Score</small>
                            <strong class="fs-4">{{ $report->overall_score ?? 'N/A' }}</strong>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-2">
                            <small class="text-muted d-block">Facial Score</small>
                            <strong class="fs-4 text-primary">{{ $report->facial_score ?? 'N/A' }}</strong>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-2">
                            <small class="text-muted d-block">Voice Score</small>
                            <strong class="fs-4">{{ $report->voice_score ?? 'N/A' }}</strong>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-2">
                            <small class="text-muted d-block">Content Score</small>
                            <strong class="fs-4">{{ $report->content_score ?? 'N/A' }}</strong>
                        </div>
                    </div>
                </div>

                <p><strong>Summary:</strong> {{ $report->summary }}</p>

                <div class="row">
                    <div class="col-md-4">
                        <h6>Strengths</h6>
                        <ul>
                            @foreach($report->strengths ?? [] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="col-md-4">
                        <h6>Improvement Areas</h6>
                        <ul>
                            @foreach($report->improvement_areas ?? [] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="col-md-4">
                        <h6>Practice Actions</h6>
                        <ul>
                            @foreach($report->practice_actions ?? [] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                @if(!empty($report->ai_meta['timeline']))
                    <hr>
                    <h6>Facial Expression Timeline</h6>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($report->ai_meta['timeline'] as $point)
                            <span class="badge bg-secondary">
                                {{ $point['second'] }}s: {{ ucfirst($point['emotion']) }} ({{ round($point['confidence'] * 100) }}%)
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="alert alert-info">No AI reports generated yet. Make sure your queue worker is running or click "Re-run AI Analysis".</div>
    @endforelse
</div>

</body>
</html>
```
---
8. Running the Application
Open two terminals in your project root (`C:\xampp\htdocs\test_AI_model`):
Terminal 1 (Web Server with 120MB upload allowance):
```powershell
   php -d upload_max_filesize=120M -d post_max_size=120M artisan serve
   ```
Terminal 2 (Background AI Queue Worker):
```powershell
   php artisan queue:work --timeout=600
   ```