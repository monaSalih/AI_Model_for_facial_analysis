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
                    <h6>Second-by-Second Facial Expression Timeline</h6>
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