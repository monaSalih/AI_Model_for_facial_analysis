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