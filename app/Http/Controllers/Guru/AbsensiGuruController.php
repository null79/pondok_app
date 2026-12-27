<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAbsensiGuruRequest;
use App\Http\Requests\UpdateAbsensiSantriRequest;
use App\Models\AbsensiGuru;
use App\Models\AbsensiSantri;
use App\Models\Guru;
use App\Models\JadwalMengajar;
use App\Models\SantriTingkat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AbsensiGuruController extends Controller
{
    public function index()
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $jadwal = JadwalMengajar::with(['kurikulum.tingkatDiniyah', 'kurikulum.mataPelajaran'])
            ->where('guru_id', $guru->id)
            ->where('is_active', true)
            ->orderByHari()
            ->orderBy('jam_mulai')
            ->get();

        $absensiHariIni = AbsensiGuru::whereIn('jadwal_mengajar_id', $jadwal->pluck('id'))
            ->whereDate('tanggal', today())
            ->pluck('status', 'jadwal_mengajar_id');

        return view('guru.absensi.index', compact('jadwal', 'absensiHariIni', 'guru'));
    }

    public function create($jadwalId)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();
        $jadwal = JadwalMengajar::with([
            'kurikulum.tingkatDiniyah',
            'kurikulum.mataPelajaran',
        ])->where('guru_id', $guru->id)->findOrFail($jadwalId);

        $absensiHariIni = AbsensiGuru::where('jadwal_mengajar_id', $jadwal->id)
            ->whereDate('tanggal', today())
            ->first();

        $pertemuanKe = AbsensiGuru::where('jadwal_mengajar_id', $jadwal->id)->count() + 1;

        $tingkatId = $jadwal->kurikulum->tingkat_diniyah_id;
        $santriList = SantriTingkat::with('santri')
            ->pesertaAktif($tingkatId, $jadwal->tahun_ajaran_id)
            ->get();

        return view('guru.absensi.create', compact(
            'jadwal', 'absensiHariIni', 'pertemuanKe', 'santriList'
        ));
    }

    public function store(StoreAbsensiGuruRequest $request, $jadwalId)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();
        $jadwal = JadwalMengajar::with('kurikulum')->where('guru_id', $guru->id)->findOrFail($jadwalId);

        try {
            $absensiGuru = DB::transaction(function () use ($request, $jadwal) {
                // Cek duplikat DI DALAM transaction (cegah race condition)
                $sudahAbsen = AbsensiGuru::where('jadwal_mengajar_id', $jadwal->id)
                    ->whereDate('tanggal', $request->tanggal)
                    ->lockForUpdate()
                    ->exists();

                if ($sudahAbsen) {
                    throw new \RuntimeException('Absensi untuk jadwal ini pada tanggal tersebut sudah ada.');
                }

                $pertemuanKe = AbsensiGuru::where('jadwal_mengajar_id', $jadwal->id)->count() + 1;

                $absensiGuru = AbsensiGuru::create([
                    'jadwal_mengajar_id' => $jadwal->id,
                    'tanggal' => $request->tanggal,
                    'pertemuan_ke' => $pertemuanKe,
                    'status' => $request->status,
                    'keterangan' => $request->keterangan,
                ]);

                // Simpan absensi santri aktif (hanya jika guru hadir)
                if ($request->status === 'hadir' && $request->filled('absensi')) {
                    $validSantriIds = SantriTingkat::pesertaAktif(
                        $jadwal->kurikulum->tingkat_diniyah_id,
                        $jadwal->tahun_ajaran_id
                    )->pluck('id')->map(fn ($id) => (int) $id)->toArray();

                    foreach ($request->absensi as $key => $data) {
                        $santriTingkatId = is_array($data) && isset($data['santri_tingkat_id'])
                            ? (int) $data['santri_tingkat_id']
                            : (int) $key;

                        if (! in_array($santriTingkatId, $validSantriIds, true)) {
                            continue;
                        }

                        AbsensiSantri::updateOrCreate(
                            [
                                'absensi_guru_id' => $absensiGuru->id,
                                'santri_tingkat_id' => $santriTingkatId,
                            ],
                            [
                                'status' => $data['status'],
                                'keterangan' => $data['keterangan'] ?? null,
                            ]
                        );
                    }
                }

                return $absensiGuru;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        } catch (\Exception $e) {
            return back()
                ->with('error', 'Gagal menyimpan absensi: '.$e->getMessage())
                ->withInput();
        }

        return redirect()->route('guru.absensi.index')
            ->with('success', 'Absensi berhasil disimpan. Pertemuan ke-'.$absensiGuru->pertemuan_ke);
    }

    public function rekap(Request $request)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $jadwalList = JadwalMengajar::with(['kurikulum.tingkatDiniyah', 'kurikulum.mataPelajaran'])
            ->where('guru_id', $guru->id)
            ->where('is_active', true)
            ->orderByHari()
            ->orderBy('jam_mulai')
            ->get();

        $selectedJadwal = $request->jadwal_id ?? $jadwalList->first()?->id;

        $rekap = AbsensiGuru::with([
            'absensiSantri.santriTingkat' => fn ($q) => $q->withTrashed(),
            'absensiSantri.santriTingkat.santri' => fn ($q) => $q->withTrashed(),
        ])
            ->where('jadwal_mengajar_id', $selectedJadwal)
            ->orderBy('tanggal', 'desc')
            ->paginate(15);

        return view('guru.absensi.rekap', compact('jadwalList', 'selectedJadwal', 'rekap'));
    }

    public function editSantri($absensiGuruId)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $absensiGuru = AbsensiGuru::with([
            'jadwalMengajar.kurikulum.tingkatDiniyah',
            'jadwalMengajar.kurikulum.mataPelajaran',
            'absensiSantri.santriTingkat' => fn ($q) => $q->withTrashed(),
            'absensiSantri.santriTingkat.santri' => fn ($q) => $q->withTrashed(),
        ])->whereHas('jadwalMengajar', function ($q) use ($guru) {
            $q->where('guru_id', $guru->id);
        })->findOrFail($absensiGuruId);

        $jadwal = $absensiGuru->jadwalMengajar;
        $tingkatId = $jadwal->kurikulum->tingkat_diniyah_id;
        $santriSudahAbsen = $absensiGuru->absensiSantri->pluck('santri_tingkat_id');

        $santriTambahan = SantriTingkat::with('santri')
            ->pesertaAktif($tingkatId, $jadwal->tahun_ajaran_id)
            ->whereNotIn('id', $santriSudahAbsen)
            ->get();

        return view('guru.absensi.edit-santri', compact('absensiGuru', 'santriTambahan'));
    }

    public function updateSantri(UpdateAbsensiSantriRequest $request, $absensiGuruId)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $absensiGuru = AbsensiGuru::with('jadwalMengajar.kurikulum')
            ->whereHas('jadwalMengajar', function ($q) use ($guru) {
                $q->where('guru_id', $guru->id);
            })->findOrFail($absensiGuruId);

        $jadwal = $absensiGuru->jadwalMengajar;

        try {
            DB::transaction(function () use ($request, $absensiGuru, $jadwal) {
                // Update absensi santri yang belum masuk Trash (riwayat santri di Trash bersifat read-only)
                foreach ($request->absensi ?? [] as $absensiSantriId => $data) {
                    AbsensiSantri::where('id', $absensiSantriId)
                        ->where('absensi_guru_id', $absensiGuru->id)
                        ->whereHas('santriTingkat', fn ($q) => $q->whereHas('santri'))
                        ->update([
                            'status' => $data['status'],
                            'keterangan' => $data['keterangan'] ?? null,
                        ]);
                }

                // Tambah santri aktif yang belum terabsen
                if ($request->filled('tambahan')) {
                    $validSantriIds = SantriTingkat::pesertaAktif(
                        $jadwal->kurikulum->tingkat_diniyah_id,
                        $jadwal->tahun_ajaran_id
                    )->pluck('id')->map(fn ($id) => (int) $id)->toArray();

                    foreach ($request->tambahan as $data) {
                        $santriTingkatId = (int) $data['santri_tingkat_id'];
                        if (! in_array($santriTingkatId, $validSantriIds, true)) {
                            continue;
                        }

                        AbsensiSantri::firstOrCreate(
                            [
                                'absensi_guru_id' => $absensiGuru->id,
                                'santri_tingkat_id' => $santriTingkatId,
                            ],
                            [
                                'status' => $data['status'],
                                'keterangan' => $data['keterangan'] ?? null,
                            ]
                        );
                    }
                }
            });
        } catch (\Exception $e) {
            return back()
                ->with('error', 'Gagal update absensi santri: '.$e->getMessage())
                ->withInput();
        }

        return redirect()->route('guru.absensi.rekap', ['jadwal_id' => $absensiGuru->jadwal_mengajar_id])
            ->with('success', 'Absensi santri berhasil diperbarui.');
    }
}
