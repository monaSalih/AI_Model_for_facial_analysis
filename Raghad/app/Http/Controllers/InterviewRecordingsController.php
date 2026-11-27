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