=====================================================================
 BAGIAN 1 - GANTI SELURUH BLOK @php ... @endphp DI BAGIAN ATAS
 (dari "@php" pertama sampai "@endphp" pertama, sebelum <div class="stk ...">)
=====================================================================

@php
    $kapasitasWadah = 6; // kg

    // Data dari route /stok
    $jarakSensor = $jarakSensor ?? null;
    $sensorTerhubung = $sensorTerhubung ?? false;
    $persenIsi = $persenIsi ?? null;   // persen dari ALAT (kolom persentase_stok)

    $adaDataSensor = $jarakSensor !== null && $sensorTerhubung;
    $jarakValid = $adaDataSensor && $jarakSensor >= 0;

    // PERSEN DIAMBIL DARI ALAT APA ADANYA (jarak 2 cm = 100%), TIDAK DIHITUNG ULANG.
    $persentase = ($jarakValid && $persenIsi !== null) ? round($persenIsi, 1) : 0;
    $persentase = max(0, min(100, $persentase));

    // Status berdasarkan jarak (tidak diubah)
    if (!$adaDataSensor || !$jarakValid) {
        $statusStok = 'Menunggu Sensor';
        $warnaStatus = 'wait';
        $keteranganStok = 'Belum ada pembacaan sensor yang valid.';
        $kondisiJarak = 'Belum tersedia';
    } elseif ($jarakSensor <= 7) {
        $statusStok = 'Stok Banyak';
        $warnaStatus = 'safe';
        $keteranganStok = 'Permukaan pakan masih tinggi dan persediaan dalam kondisi banyak.';
        $kondisiJarak = 'Stok Banyak';
    } elseif ($jarakSensor <= 16) {
        $statusStok = 'Stok Cukup';
        $warnaStatus = 'warning';
        $keteranganStok = 'Persediaan pakan masih mencukupi, namun petani perlu mempersiapkan pengisian.';
        $kondisiJarak = 'Stok Cukup';
    } else {
        $statusStok = 'Stok Habis';
        $warnaStatus = 'danger';
        $keteranganStok = 'Persediaan pakan habis atau hampir habis dan perlu segera diisi kembali.';
        $kondisiJarak = 'Stok Habis';
    }
@endphp


=====================================================================
 BAGIAN 2 - LEGEND PERSEN (3 badge di bagian "KETERANGAN BATAS PERSENTASE")
 Ganti komentar + 3 teks badge:
=====================================================================

{{-- Persentase dari alat: (24 - jarak) / 22 x 100. Batas 7 cm = 77,3% dan 16 cm = 36,4% --}}

  badge Stok Banyak  :  &ge; 77,3%
  badge Stok Cukup   :  36,4% - 77,3%
  badge Stok Habis   :  &lt; 36,4%


=====================================================================
 BAGIAN 3 - GANTI SELURUH BLOK <script> ... </script> DI PALING BAWAH
=====================================================================

<script>
document.addEventListener('DOMContentLoaded', function () {

    const fmt = (n) => n.toFixed(1).replace('.', ',');
    const el  = (id) => document.getElementById(id);
    const setText = (id, t) => { const e = el(id); if (e) e.textContent = t; };

    // 3 kondisi berdasarkan jarak (sama dengan blok @php)
    function statusDariJarak(j) {
        if (j <= 7)  return ['Stok Banyak', 'safe', 'Permukaan pakan masih tinggi dan persediaan dalam kondisi banyak.', 'Stok Banyak'];
        if (j <= 16) return ['Stok Cukup', 'warning', 'Persediaan pakan masih mencukupi, namun petani perlu mempersiapkan pengisian.', 'Stok Cukup'];
        return ['Stok Habis', 'danger', 'Persediaan pakan habis atau hampir habis dan perlu segera diisi kembali.', 'Stok Habis'];
    }

    async function updateSensorData() {
        try {
            // PERBAIKAN: 'no-store' (sebelumnya 'no-' -> tidak valid, fetch error)
            const response = await fetch('/api/sensor-data/latest?t=' + Date.now(), { cache: 'no-store' });
            if (!response.ok) throw new Error('Gagal mengambil data sensor');

            const result = await response.json();
            const data = result.data;

            const terhubung = result.sensor_terhubung === true;

            const jarak = data && data.jarak !== null ? Number(data.jarak) : NaN;
            const valid = terhubung && !isNaN(jarak) && jarak >= 0;

            // Koneksi
            const status = el('status-koneksi');
            if (status) {
                status.textContent = terhubung ? 'Terhubung' : 'Tidak Terhubung';
                status.className = terhubung ? 'badge bg-success' : 'badge bg-secondary';
            }
            setText('keterangan-koneksi', terhubung ? 'Perangkat berhasil terhubung.' : 'Menunggu koneksi perangkat.');

            // Jarak
            document.querySelectorAll('.nilai-jarak-sensor')
                .forEach(e => { e.textContent = valid ? fmt(jarak) : '---'; });

            // Load cell
            setText('nilai-berat-loadcell',
                terhubung && data && data.berat_g != null ? fmt(Number(data.berat_g)) : '---');
            setText('nilai-berat-sma',
                terhubung && data && data.berat_sma != null ? fmt(Number(data.berat_sma)) : '---');

            // PERSEN: pakai persentase_stok dari alat, BUKAN hitung ulang dari jarak
            let persen = 0;
            let st = ['Menunggu Sensor', 'wait', 'Belum ada pembacaan sensor yang valid.', 'Belum tersedia'];
            if (valid) {
                persen = parseFloat(data.persentase_stok);
                if (isNaN(persen)) persen = 0;
                persen = Math.max(0, Math.min(100, persen));
                st = statusDariJarak(jarak);
            }

            setText('nilai-persen', valid ? fmt(persen) + '%' : 'Belum ada data');
            setText('keterangan-stok', st[2]);
            setText('kondisi-jarak', st[3]);

            const badge = el('badge-status');
            if (badge) {
                badge.textContent = st[0];
                badge.className = 'stk-badge stk-badge-' + st[1] + ' badge px-3 py-2 rounded-pill';
            }

            const bar = el('bar-isi');
            if (bar) {
                bar.style.width = persen + '%';
                bar.setAttribute('aria-valuenow', persen);
                bar.className = 'progress-bar rounded-pill stk-progress-' + st[1];
            }

        } catch (error) {
            console.error('Monitoring sensor:', error);
        }
    }

    updateSensorData();
    setInterval(updateSensorData, 2000);
});
</script>