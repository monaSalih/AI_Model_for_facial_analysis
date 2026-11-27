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