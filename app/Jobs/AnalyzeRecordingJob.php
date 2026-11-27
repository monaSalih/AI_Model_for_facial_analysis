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