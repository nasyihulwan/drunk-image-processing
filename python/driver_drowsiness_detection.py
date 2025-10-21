import cv2
import numpy as np
import mediapipe as mp # type: ignore
import json
import os
from datetime import datetime
from flask import Flask, Response, jsonify # type: ignore
from flask_cors import CORS # type: ignore

app = Flask('\\_\_main\_\_\\')
CORS(app)

# Initialize Mediapipe
mp_face_mesh = mp.solutions.face_mesh
face_mesh = mp_face_mesh.FaceMesh(
    static_image_mode=False,
    max_num_faces=1,
    refine_landmarks=True
)

# Thresholds
EAR_THRESHOLD = 0.2
MAR_THRESHOLD = 0.4
CONSEC_FRAMES = 5

# Global variables
frame_count = 0
yawn_count = 0
eye_closed_count = 0
yawn_times = 0
current_status = 'waiting'
status_message = 'Menunggu Deteksi...'

# State flags for one-time counting per event (Implied: state management for event counting)
yawning_in_progress = False
eye_closing_in_progress = False

# Indices for landmarks
left_eye_indices = [33, 160, 158, 133, 153, 144]
right_eye_indices = [362, 385, 387, 263, 373, 380]
mouth_indices = [61, 291, 13, 14]

# Camera
camera = None

def calculate_EAR(landmarks, indices, frame_width, frame_height):
    eye = np.array([(landmarks[i].x * frame_width, landmarks[i].y * frame_height) for i in indices])
    hor_distance = np.linalg.norm(eye[0] - eye[3])
    ver_distance1 = np.linalg.norm(eye[1] - eye[5])
    ver_distance2 = np.linalg.norm(eye[2] - eye[4])
    return (ver_distance1 + ver_distance2) / (2.0 * hor_distance)

def calculate_MAR(landmarks, indices, frame_width, frame_height):
    mouth = np.array([(landmarks[i].x * frame_width, landmarks[i].y * frame_height) for i in indices])
    hor_distance = np.linalg.norm(mouth[0] - mouth[1])
    ver_distance = np.linalg.norm(mouth[2] - mouth[3])
    return ver_distance / hor_distance

def generate_frames():
    global frame_count, yawn_count, eye_closed_count, yawn_times, current_status, status_message, camera
    global yawning_in_progress, eye_closing_in_progress # Must access state flags globally

    if camera is None: # Only open camera if not already open (prevents opening twice)
        camera = cv2.VideoCapture(0)

    # Original redundant call removed: camera = cv2.VideoCapture(0)
    TARGET_WIDTH = 640
    TARGET_HEIGHT = 400

    while True:
        success, frame = camera.read()
        if not success:
            break

    # Resize frame agar sesuai container di frontend
        frame = cv2.resize(frame, (TARGET_WIDTH, TARGET_HEIGHT))
        try:
            rgb_frame = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
            results = face_mesh.process(rgb_frame)
            frame_height, frame_width, _ = frame.shape

            current_status = 'active'
            status_message = 'Aktif - Tidak Ada Tanda Kantuk'

            if results.multi_face_landmarks:
                for face_landmarks in results.multi_face_landmarks:
                    # EAR Calculation
                    left_EAR = calculate_EAR(face_landmarks.landmark, left_eye_indices, frame_width, frame_height)
                    right_EAR = calculate_EAR(face_landmarks.landmark, right_eye_indices, frame_width, frame_height)
                    EAR = (left_EAR + right_EAR) / 2.0

                    # MAR Calculation
                    MAR = calculate_MAR(face_landmarks.landmark, mouth_indices, frame_width, frame_height)

                    font = cv2.FONT_HERSHEY_SIMPLEX
                    font_scale = 0.7
                    font_thickness = 2
                    color_active = (0, 255, 0)
                    color_drowsy = (0, 0, 255)
                    text_y = 40

                    # Check drowsiness
                    if EAR < EAR_THRESHOLD:
                        frame_count += 1
                        if frame_count >= CONSEC_FRAMES:
                            if not eye_closing_in_progress: # Only count if not already closing
                                eye_closed_count += 1
                                eye_closing_in_progress = True # Set flag to prevent recount

                            current_status = 'drowsy'
                            status_message = "PERINGATAN: Mata Tertutup!"
                            cv2.putText(frame, status_message, (10, text_y), font, font_scale, color_drowsy, font_thickness)
                    else:
                        frame_count = 0
                        eye_closing_in_progress = False # Reset flag when eyes open

                    # Check yawning
                    if MAR > MAR_THRESHOLD:
                        yawn_count += 1
                        if yawn_count >= 3:
                            if not yawning_in_progress: # Only count if not already yawning
                                yawn_times += 1
                                yawning_in_progress = True # Set flag to prevent recount

                            current_status = 'drowsy'
                            status_message = "PERINGATAN: Menguap!"
                            cv2.putText(frame, status_message, (10, text_y + 30), font, font_scale, color_drowsy, font_thickness)
                    else:
                        yawn_count = 0
                        yawning_in_progress = False # Reset flag when mouth closes

                    # Display status
                    if current_status == 'active':
                        cv2.putText(frame, "Status: Aktif", (10, text_y), font, font_scale, color_active, font_thickness)

                    # Draw landmarks
                    for idx in left_eye_indices + right_eye_indices + mouth_indices:
                        x = int(face_landmarks.landmark[idx].x * frame_width)
                        y = int(face_landmarks.landmark[idx].y * frame_height)
                        cv2.circle(frame, (x, y), 2, (0, 255, 0), -1)

                    # Draw rectangle
                    x_min = int(min([p.x for p in face_landmarks.landmark]) * frame_width)
                    x_max = int(max([p.x for p in face_landmarks.landmark]) * frame_width)
                    y_min = int(min([p.y for p in face_landmarks.landmark]) * frame_height)
                    y_max = int(max([p.y for p in face_landmarks.landmark]) * frame_height)
                    cv2.rectangle(frame, (x_min, y_min), (x_max, y_max), (0, 0, 255), 2)
            else:
                current_status = 'waiting'
                status_message = 'No Face Detected'

                # Reset counts/flags if face is lost
                frame_count = 0
                yawn_count = 0
                yawning_in_progress = False
                eye_closing_in_progress = False

            # Encode frame
            ret, buffer = cv2.imencode('.jpg', frame)
            frame = buffer.tobytes()

            yield (b'--frame\r\n'
                    b'Content-Type: image/jpeg\r\n\r\n' + frame + b'\r\n')

        except Exception as e:
            print(f"Error: {e}")
            break

@app.route('/video_feed')
def video_feed():
    return Response(generate_frames(),
                    mimetype='multipart/x-mixed-replace; boundary=frame')

@app.route('/status')
def get_status():
    return jsonify({
        'status': current_status,
        'message': status_message,
        'eye_closed_count': eye_closed_count,
        'yawn_count': yawn_times
    })

@app.route('/stop')
def stop_camera():
    global camera
    if camera is not None:
        camera.release()
        camera = None # Set to None to allow restart
    return jsonify({'status': 'stopped'})

if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5000, debug=False, threaded=True)
