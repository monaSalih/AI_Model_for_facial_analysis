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

        mediaRecorder = new MediaRecorder(stream, {
    mimeType: 'video/webm',
    videoBitsPerSecond: 250000 // 250 kbps keeps file size small
});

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
            const err = await response.json();
            statusMsg.textContent = err.message || 'Upload failed. Please try again.';
            uploadBtn.disabled = false;
        }
    });

    initCamera();
</script>

</body>
</html>