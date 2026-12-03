<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PerangkatIot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class IoTController extends Controller
{
    private function resolveDevice(Request $request): ?PerangkatIot
    {
        $device = $request->user();
        if ($device instanceof PerangkatIot) {
            return $device;
        }
        return PerangkatIot::first();
    }

    private function touchDevice(?PerangkatIot $device): void
    {
        if ($device) {
            $device->update([
                'status'    => 'online',
                'last_seen' => now(),
            ]);
        }
    }

    /**
     * GET /api/iot/jadwal
     */
    public function getJadwal(Request $request)
    {
        $device = $this->resolveDevice($request);

        $rows = DB::table('jadwal_pakans')
            ->select('waktu', 'porsi')
            ->orderBy('waktu')
            ->get();

        $jadwalEsp = $rows->map(function ($row) {
            return [
                'jam'      => Carbon::parse($row->waktu)->format('H:i'),
                'target_g' => (int) $row->porsi,
            ];
        });

        $this->touchDevice($device);

        return response()->json([
            'success'      => true,
            'waktu_server' => now()->format('Y-m-d H:i:s'),
            'jadwal'       => $jadwalEsp,
        ], 200);
    }

    /**
     * POST /api/iot/monitoring-stok
     * Input dari ESP32: jarak, persen_isi, status_fuzzy, berat_g
     *
     * PENTING: persen_isi dan status_fuzzy dihitung di ESP32 (rumus volume tabung +
     * fuzzy Mamdani, sesuai kalibrasi). Server hanya MENYIMPAN, tidak menghitung ulang.
     * Saat sensor tidak terbaca (jarak < 2 cm / tanpa pantulan), ESP32 mengirim
     * status_fuzzy=ERROR dan persen_isi=0.
     */
    public function storeMonitoring(Request $request)
    {
        $device = $this->resolveDevice($request);

        $validator = Validator::make($request->all(), [
            'jarak'        => 'required|numeric|min:0|max:400',
            'persen_isi'   => 'nullable|numeric|between:0,100',
            'status_fuzzy' => 'nullable|string|in:CUKUP,SEDANG,HABIS,ERROR',
            'berat_g'      => 'nullable|numeric|between:-1000,10000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $kapasitasMaxGram = 1000;
        $persen = (float) ($request->input('persen_isi', 0));
        $estimasiGram = ($persen / 100) * $kapasitasMaxGram;
        $statusFuzzy = strtoupper((string) $request->input('status_fuzzy', ''));

        $id = DB::table('monitoring_stoks')->insertGetId([
            'perangkat_iot_id' => $device ? $device->id : 1,
            'jarak_sensor'     => $request->input('jarak'),
            'stok_gram'        => $estimasiGram,
            'persentase_stok'  => $persen,
            'status_fuzzy'     => $statusFuzzy !== '' ? $statusFuzzy : null,
            'berat_g'          => $request->input('berat_g'),
            'waktu_pembacaan'  => now(),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $this->touchDevice($device);

        return response()->json([
            'success' => true,
            'id'      => $id,
        ], 200);
    }

    /**
     * POST /api/iot/riwayat-pakan
     */
    public function storeRiwayat(Request $request)
    {
        $device = $this->resolveDevice($request);

        $jamInput = $request->input('jam');
        if (empty($jamInput)) {
            $jamInput = now()->format('H:i');
        }

        $tanggalHariIni = now()->format('Y-m-d');
        $waktuPakan = strlen($jamInput) === 5 ? $jamInput . ':00' : $jamInput;
        $trxId = 'TRX-' . str_replace('-', '', $tanggalHariIni) . '-' . str_replace(':', '', $waktuPakan);

        $existing = DB::table('riwayat_pakans')->where('transaction_id', $trxId)->first();
        if ($existing) {
            $this->touchDevice($device);
            return response()->json(['success' => true, 'duplicate' => true], 200);
        }

        $jadwalMatch = DB::table('jadwal_pakans')
            ->where('waktu', 'like', substr($jamInput, 0, 5) . '%')
            ->first();

        DB::table('riwayat_pakans')->insert([
            'perangkat_iot_id' => $device ? $device->id : 1,
            'transaction_id'   => $trxId,
            'jadwal_pakan_id'  => $jadwalMatch ? $jadwalMatch->id : null,
            'tanggal'          => $tanggalHariIni,
            'waktu'            => $waktuPakan,
            'porsi_target'     => (float) $request->input('target_g', 0),
            'porsi_aktual'     => (float) $request->input('aktual_g', 0),
            'sisa_g'           => $request->has('sisa_g') ? max(0, (float) $request->input('sisa_g')) : null,
            'status'           => ((int) $request->input('error', 0) === 0) ? 'berhasil' : 'gagal',
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $this->touchDevice($device);

        return response()->json(['success' => true], 200);
    }

    /**
     * POST /api/iot/status
     */
    public function updateStatus(Request $request)
    {
        $device = $this->resolveDevice($request);
        $this->touchDevice($device);

        return response()->json(['success' => true], 200);
    }
}