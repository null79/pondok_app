<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateNilaiRequest;
use App\Http\Requests\StoreNilaiRequest;
use App\Models\Guru;
use App\Models\JadwalMengajar;
use App\Models\JenisUjian;
use App\Models\Nilai;
use App\Models\SantriTingkat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NilaiController extends Controller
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

        return view('guru.nilai.index', compact('jadwal'));
    }

    public function create(CreateNilaiRequest $request)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $jadwal = JadwalMengajar::with([
            'kurikulum.tingkatDiniyah',
            'kurikulum.mataPelajaran',
        ])->where('guru_id', $guru->id)->findOrFail($request->jadwal_id);

        $jenisUjian = JenisUjian::findOrFail($request->jenis_ujian_id);
        $jenisUjianList = JenisUjian::all();

        $santriList = SantriTingkat::with('santri')
            ->pesertaAktif($jadwal->kurikulum->tingkat_diniyah_id, $jadwal->tahun_ajaran_id)
            ->get();

        $nilaiExisting = Nilai::where('kurikulum_id', $jadwal->kurikulum_id)
            ->where('jenis_ujian_id', $jenisUjian->id)
            ->where('guru_id', $guru->id)
            ->whereDate('tanggal_ujian', $request->tanggal_ujian)
            ->pluck('nilai', 'santri_tingkat_id');

        $tanggalUjianLain = Nilai::where('kurikulum_id', $jadwal->kurikulum_id)
            ->where('jenis_ujian_id', $jenisUjian->id)
            ->where('guru_id', $guru->id)
            ->whereDate('tanggal_ujian', '!=', $request->tanggal_ujian)
            ->orderBy('tanggal_ujian')
            ->get()
            ->pluck('tanggal_ujian')
            ->map(fn ($tgl) => $tgl->format('d M Y'))
            ->unique()
            ->values();

        return view('guru.nilai.create', compact(
            'jadwal', 'jenisUjian', 'jenisUjianList',
            'santriList', 'nilaiExisting', 'tanggalUjianLain'
        ));
    }

    public function store(StoreNilaiRequest $request)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $jadwal = JadwalMengajar::where('guru_id', $guru->id)
            ->findOrFail($request->jadwal_id);

        try {
            DB::transaction(function () use ($request, $jadwal, $guru) {
                foreach ($request->nilai as $santriTingkatId => $nilaiAngka) {
                    if ($nilaiAngka === null || $nilaiAngka === '') {
                        continue;
                    }

                    $existingNilai = Nilai::where('santri_tingkat_id', $santriTingkatId)
                        ->where('kurikulum_id', $jadwal->kurikulum_id)
                        ->where('jenis_ujian_id', $request->jenis_ujian_id)
                        ->where('guru_id', $guru->id)
                        ->whereDate('tanggal_ujian', $request->tanggal_ujian)
                        ->first();

                    if ($existingNilai) {
                        $existingNilai->update(['nilai' => $nilaiAngka]);
                    } else {
                        Nilai::create([
                            'santri_tingkat_id' => $santriTingkatId,
                            'kurikulum_id' => $jadwal->kurikulum_id,
                            'jenis_ujian_id' => $request->jenis_ujian_id,
                            'tanggal_ujian' => $request->tanggal_ujian,
                            'guru_id' => $guru->id,
                            'nilai' => $nilaiAngka,
                        ]);
                    }
                }
            });
        } catch (\Exception $e) {
            return back()
                ->with('error', 'Gagal menyimpan nilai: '.$e->getMessage())
                ->withInput();
        }

        return redirect()->route('guru.nilai.index')
            ->with('success', 'Nilai berhasil disimpan.');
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

        // Guard: kalau tidak ada jadwal sama sekali
        if (! $selectedJadwal) {
            return redirect()->route('guru.nilai.index')
                ->with('error', 'Anda belum memiliki jadwal mengajar aktif.');
        }

        // Scope ke guru_id
        $jadwal = JadwalMengajar::with(['kurikulum.tingkatDiniyah', 'kurikulum.mataPelajaran'])
            ->where('guru_id', $guru->id)
            ->findOrFail($selectedJadwal);

        $jenisUjianList = JenisUjian::all();

        $nilaiData = Nilai::where('kurikulum_id', $jadwal->kurikulum_id)
            ->where('guru_id', $guru->id)
            ->whereHas('santriTingkat', fn ($q) => $q->withTrashed()->where('tahun_ajaran_id', $jadwal->tahun_ajaran_id))
            ->orderBy('tanggal_ujian')
            ->orderBy('id')
            ->get()
            ->groupBy('santri_tingkat_id');

        $recordedSantriIds = $nilaiData->keys();

        $santriList = SantriTingkat::with(['santri' => fn ($q) => $q->withTrashed()])
            ->where('tingkat_id', $jadwal->kurikulum->tingkat_diniyah_id)
            ->where('tahun_ajaran_id', $jadwal->tahun_ajaran_id)
            ->where(function ($q) use ($recordedSantriIds) {
                $q->where(function ($active) {
                    $active->where('status', 'aktif')
                        ->whereHas('santri', fn ($s) => $s->where('status', 'aktif'));
                });
                if ($recordedSantriIds->isNotEmpty()) {
                    $q->orWhereIn('id', $recordedSantriIds);
                }
            })
            ->get();

        return view('guru.nilai.rekap', compact(
            'jadwalList', 'selectedJadwal', 'jadwal',
            'jenisUjianList', 'santriList', 'nilaiData'
        ));
    }

    public static function konversiHuruf($nilai)
    {
        if ($nilai >= 90) {
            return 'A';
        }
        if ($nilai >= 80) {
            return 'B';
        }
        if ($nilai >= 70) {
            return 'C';
        }
        if ($nilai >= 60) {
            return 'D';
        }

        return 'E';
    }
}
