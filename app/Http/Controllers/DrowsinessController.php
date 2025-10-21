<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class DrowsinessController extends Controller
{
    // Tampilkan halaman
    public function index()
    {
        return view('drowsiness.index');
    }

    // Start Detection → cukup panggil server Python (optional)
    public function startDetection()
    {
        // Kalau Flask server sudah jalan di server lain, Laravel cukup respond sukses
        return response()->json([
            'status' => 'success',
            'message' => 'Deteksi siap. Pastikan Python server berjalan di alamat yang sudah dikonfigurasi.'
        ]);
    }

    // Stop Detection → sama, bisa panggil API Flask stop jika ada endpoint stop
    public function stopDetection()
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Deteksi dihentikan.'
        ]);
    }

    // Ambil status dari server Python
    public function getStatus()
    {
        $flaskUrl = 'http://localhost:5000/status';
        try {
            $response = Http::timeout(2)->get($flaskUrl);
            return $response->json();
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'waiting',
                'message' => 'Menunggu Deteksi...',
                'eye_closed_count' => 0,
                'yawn_count' => 0
            ]);
        }
    }
}
