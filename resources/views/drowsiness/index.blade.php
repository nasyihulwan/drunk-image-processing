<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Driver Drowsiness Detection System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>

<body class="bg-gray-50 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <!-- Header -->
            <div class="bg-white border-b p-6">
                <h2 class="text-2xl font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-eye"></i> Driver Drowsiness Detection System
                </h2>
                <p class="text-gray-500 mt-1">Monitor pengemudi secara real-time untuk deteksi kantuk dan menguap</p>
            </div>

            <!-- Body -->
            <div class="p-6 grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- Video Section -->
                <div class="md:col-span-2 bg-black rounded-lg relative flex items-center justify-center min-h-[400px]">
                    <div id="videoPlaceholder" class="text-center text-white">
                        <i class="fas fa-video fa-5x mb-3"></i>
                        <h4 class="text-xl font-semibold">Kamera Belum Aktif</h4>
                        <p>Klik tombol "Start Detection" untuk memulai monitoring</p>
                    </div>
                    <img id="videoStream" class="hidden w-full h-auto" src="" alt="Video Stream">
                </div>

                <!-- Control Panel -->
                <div class="space-y-4">
                    <!-- Status Display -->
                    <div id="statusDisplay"
                        class="p-4 rounded-lg text-center font-semibold text-gray-700 bg-yellow-100 border border-yellow-200">
                        <i class="fas fa-clock fa-2x mb-2"></i>
                        <div>Menunggu Deteksi...</div>
                    </div>

                    <!-- Counters -->
                    <div class="p-4 border-l-4 border-blue-500 bg-gray-50 rounded-lg flex justify-between items-center">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-eye-slash"></i> Mata Tertutup
                        </div>
                        <div class="text-2xl font-bold text-blue-500" id="eyeClosedCount">0</div>
                    </div>

                    <div
                        class="p-4 border-l-4 border-green-500 bg-gray-50 rounded-lg flex justify-between items-center">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-yawn"></i> Menguap
                        </div>
                        <div class="text-2xl font-bold text-green-500" id="yawnCount">0</div>
                    </div>

                    <!-- Control Buttons -->
                    <div class="flex flex-col gap-3 mt-4">
                        <button id="startBtn"
                            class="py-3 px-6 text-white font-semibold rounded-lg bg-blue-400 hover:bg-blue-500 flex items-center justify-center gap-2">
                            <i class="fas fa-play"></i> Start Detection
                        </button>
                        <button id="stopBtn" disabled
                            class="py-3 px-6 text-white font-semibold rounded-lg bg-red-400 hover:bg-red-500 flex items-center justify-center gap-2">
                            <i class="fas fa-stop"></i> Stop Detection
                        </button>
                    </div>

                    <!-- Alert Section -->
                    <div id="alertSection" class="mt-4"></div>
                </div>
            </div>

            <!-- Information Section -->
            <div class="p-6 border-t bg-gray-50">
                <h5 class="text-gray-700 font-semibold flex items-center gap-2 mb-2"><i class="fas fa-info-circle"></i>
                    Informasi Sistem</h5>
                <ul class="list-disc pl-5 text-gray-600">
                    <li>Sistem menggunakan MediaPipe Face Mesh untuk deteksi wajah</li>
                    <li>Video stream berjalan di server Python Flask</li>
                    <li>Eye Aspect Ratio (EAR) untuk deteksi mata tertutup</li>
                    <li>Mouth Aspect Ratio (MAR) untuk deteksi menguap</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        $(document).ready(function() {
            const PYTHON_SERVER = 'http://localhost:5000'; // Ganti sesuai server Python Flask
            let isRunning = false;
            let statusInterval;

            showAlert('warning', 'Sistem deteksi belum dimulai');

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            function showAlert(type, message) {
                const color = type === 'success' ? 'green' : type === 'danger' ? 'red' : 'blue';
                const html =
                    `<div class="bg-${color}-100 border border-${color}-200 text-${color}-700 px-4 py-3 rounded relative mb-2">${message}</div>`;
                $('#alertSection').html(html);
                setTimeout(() => {
                    $('.alert').fadeOut()
                }, 5000);
            }

            function updateCounters(data) {
                $('#eyeClosedCount').text(data.eye_closed_count || 0);
                $('#yawnCount').text(data.yawn_count || 0);
            }

            function updateStatus(status, message) {
                const statusBox = $('#statusDisplay');
                statusBox.removeClass(
                    'bg-green-100 bg-yellow-100 bg-red-100 border-green-200 border-yellow-200 border-red-200 text-green-700 text-yellow-700 text-red-700 animate-pulse'
                );

                if (status === 'active') {
                    statusBox.addClass('bg-green-100 border border-green-200 text-green-700');
                    statusBox.html(
                        `<i class="fas fa-check-circle fa-2x mb-2"></i><div>${message || 'Aktif - Tidak Ada Tanda Kantuk'}</div>`
                    );
                } else if (status === 'drowsy') {
                    statusBox.addClass('bg-red-100 border border-red-200 text-red-700 animate-pulse');
                    statusBox.html(
                        `<i class="fas fa-exclamation-triangle fa-2x mb-2"></i><div>${message || 'PERINGATAN: Tanda Kantuk Terdeteksi!'}</div>`
                    );
                } else {
                    statusBox.addClass('bg-yellow-100 border border-yellow-200 text-yellow-700');
                    statusBox.html(
                        `<i class="fas fa-clock fa-2x mb-2"></i><div>${message || 'Menunggu Deteksi...'}</div>`);
                }
            }

            function startStatusPolling() {
                statusInterval = setInterval(function() {
                    if (isRunning) {
                        $.get('/drowsiness/status', function(data) {
                            updateCounters(data);
                            updateStatus(data.status, data.message);
                        });
                    }
                }, 1000);
            }

            $('#startBtn').click(function() {
                $.post('/drowsiness/start', {}, function() {
                    isRunning = true;
                    $('#startBtn').prop('disabled', true);
                    $('#stopBtn').prop('disabled', false);
                    $('#videoPlaceholder').hide();
                    $('#videoStream').attr('src', PYTHON_SERVER + '/video_feed').show();
                    showAlert('success', 'Sistem deteksi siap!');
                    startStatusPolling();
                }).fail(function() {
                    showAlert('danger', 'Gagal memulai deteksi. Pastikan server Python berjalan!');
                });
            });

            $('#stopBtn').click(function() {
                $.post('/drowsiness/stop', {}, function() {
                    isRunning = false;
                    $('#startBtn').prop('disabled', false);
                    $('#stopBtn').prop('disabled', true);
                    $('#videoStream').attr('src', '').hide();
                    $('#videoPlaceholder').show();
                    updateStatus('waiting', 'Menunggu Deteksi...');
                    showAlert('info', 'Sistem deteksi dihentikan');
                    clearInterval(statusInterval);
                });
            });
        });
    </script>
</body>

</html>
