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
        # Center crop where the candidate's face sits on webcam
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