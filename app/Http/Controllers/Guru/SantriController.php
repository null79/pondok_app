<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\JadwalMengajar;
use App\Models\SantriTingkat;
use App\Models\TingkatDiniyah;
use Illuminate\Http\Request;

class SantriController extends Controller
{
    public function index(Request $request)
    {
        $guru = Guru::where('user_id', session('user_id'))->firstOrFail();

        $jadwalAktif = JadwalMengajar::where('jadwal_mengajar.guru_id', $guru->id)
            ->where('jadwal_mengajar.is_active', true)
            ->join('kurikulum', 'jadwal_mengajar.kurikulum_id', '=', 'kurikulum.id')
            ->select('jadwal_mengajar.tahun_ajaran_id', 'kurikulum.tingkat_diniyah_id')
            ->get();

        $tingkatIds = $jadwalAktif->pluck('tingkat_diniyah_id')->unique();

        $tingkatList = TingkatDiniyah::whereIn('id', $tingkatIds)
            ->orderBy('urutan')
            ->get();

        $selectedTingkat = $request->tingkat_id ?? $tingkatList->first()?->id;

        $tahunIdsForTingkat = $jadwalAktif
            ->filter(fn ($j) => (int) $j->tingkat_diniyah_id === (int) $selectedTingkat)
            ->pluck('tahun_ajaran_id')
            ->unique()
            ->values();

        $santriList = $selectedTingkat
            ? SantriTingkat::with('santri')
                ->pesertaAktif($selectedTingkat, $tahunIdsForTingkat)
                ->get()
            : collect();

        return view('guru.santri.index', compact('tingkatList', 'selectedTingkat', 'santriList'));
    }

    public function show($id)
    {
        $santriTingkat = SantriTingkat::with([
            'santri' => fn ($q) => $q->withTrashed(),
            'tingkat',
            'tahunAjaran',
        ])->findOrFail($id);

        return view('guru.santri.show', compact('santriTingkat'));
    }
}