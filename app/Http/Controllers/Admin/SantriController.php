<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSantriRequest;
use App\Models\Santri;
use App\Models\SantriTingkat;
use App\Models\TahunAjaran;
use App\Models\TingkatDiniyah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SantriController extends Controller
{
    public function index(Request $request)
    {
        $santri = Santri::with(['santriTingkat.tingkat'])
            ->when($request->search, fn ($q) => $q
                ->where(function ($sub) use ($request) {
                    $sub->where('nama_lengkap', 'like', '%'.$request->search.'%')
                        ->orWhere('nis', 'like', '%'.$request->search.'%');
                })
            )
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $tingkatList = TingkatDiniyah::where('is_active', true)->orderBy('urutan')->get();

        return view('admin.santri.index', compact('santri', 'tingkatList'));
    }

    public function show($id)
    {
        $santri = Santri::with([
            'santriTingkat.tingkat',
            'santriTingkat.tahunAjaran',
            'orangTua.user',
            'pendaftaran',
        ])->findOrFail($id);

        return view('admin.santri.show', compact('santri'));
    }

    public function edit($id)
    {
        $santri = Santri::with('santriTingkat.tingkat')->findOrFail($id);
        $tingkatList = TingkatDiniyah::where('is_active', true)->orderBy('urutan')->get();
        $tahunAjaranAktif = TahunAjaran::where('is_active', true)->first();

        return view('admin.santri.edit', compact('santri', 'tingkatList', 'tahunAjaranAktif'));
    }

    public function update(UpdateSantriRequest $request, $id)
    {
        $santri = Santri::findOrFail($id);

        try {
            DB::transaction(function () use ($request, $santri) {
                $santri->update($request->only([
                    'nis', 'nama_lengkap', 'tempat_lahir', 'tanggal_lahir',
                    'jenis_kelamin', 'alamat', 'telepon', 'status',
                ]));

                $tahunAjaran = TahunAjaran::where('is_active', true)->first();
                $statusSantri = $santri->status;
                $tanggalSelesai = in_array($statusSantri, ['lulus', 'keluar', 'pindah'])
                    ? now()->toDateString()
                    : null;

                if ($statusSantri !== 'aktif') {
                    // Sinkronkan seluruh riwayat tingkat yang masih aktif (termasuk tahun ajaran sebelumnya)
                    // menjadi lulus/keluar tanpa menghapus data historis absensi & nilai.
                    SantriTingkat::where('santri_id', $santri->id)
                        ->where('status', 'aktif')
                        ->get()
                        ->each(function (SantriTingkat $st) use ($statusSantri, $tanggalSelesai) {
                            $st->update([
                                'status'          => $statusSantri,
                                'tanggal_selesai' => $st->tanggal_selesai ?? $tanggalSelesai,
                            ]);
                        });

                    if ($tahunAjaran && $request->filled('tingkat_id')) {
                        $existingTahunAktif = SantriTingkat::where('santri_id', $santri->id)
                            ->where('tahun_ajaran_id', $tahunAjaran->id)
                            ->first();

                        if ($existingTahunAktif) {
                            $existingTahunAktif->update([
                                'tingkat_id'      => $request->tingkat_id,
                                'status'          => $statusSantri,
                                'tanggal_selesai' => $existingTahunAktif->tanggal_selesai ?? $tanggalSelesai,
                            ]);
                        } elseif (! SantriTingkat::where('santri_id', $santri->id)->exists()) {
                            SantriTingkat::create([
                                'santri_id'       => $santri->id,
                                'tahun_ajaran_id' => $tahunAjaran->id,
                                'tingkat_id'      => $request->tingkat_id,
                                'tanggal_mulai'   => now()->toDateString(),
                                'tanggal_selesai' => $tanggalSelesai,
                                'status'          => $statusSantri,
                            ]);
                        }
                    }
                } elseif ($tahunAjaran && $request->filled('tingkat_id')) {
                    // Tutup riwayat tingkat aktif pada tahun ajaran lama saat santri aktif di tahun ajaran baru
                    SantriTingkat::where('santri_id', $santri->id)
                        ->where('tahun_ajaran_id', '!=', $tahunAjaran->id)
                        ->where('status', 'aktif')
                        ->get()
                        ->each(function (SantriTingkat $st) {
                            $st->update([
                                'status'          => 'lulus',
                                'tanggal_selesai' => $st->tanggal_selesai ?? now()->toDateString(),
                            ]);
                        });

                    $santriTingkat = SantriTingkat::firstOrNew([
                        'santri_id'       => $santri->id,
                        'tahun_ajaran_id' => $tahunAjaran->id,
                    ]);

                    $santriTingkat->tingkat_id      = $request->tingkat_id;
                    $santriTingkat->status          = 'aktif';
                    $santriTingkat->tanggal_selesai = null;

                    if (! $santriTingkat->exists) {
                        $santriTingkat->tanggal_mulai = now()->toDateString();
                    }

                    $santriTingkat->save();
                }
            });
        } catch (\Exception $e) {
            return back()
                ->with('error', 'Gagal update santri: '.$e->getMessage())
                ->withInput();
        }

        return redirect()->route('admin.santri.show', $santri->id)
            ->with('success', 'Data santri berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $santri = Santri::findOrFail($id);

        if ($santri->status === 'aktif') {
            return back()->with('error', 'Tidak bisa menghapus santri yang masih aktif.');
        }

        $santri->delete();

        return redirect()->route('admin.santri.index')
            ->with('success', 'Data santri berhasil dihapus. Data masih bisa dipulihkan di halaman Trash.');
    }

    public function trash(Request $request)
    {
        $santri = Santri::onlyTrashed()
            ->with(['santriTingkat.tingkat'])
            ->when($request->search, fn ($q) => $q
                ->where(function ($sub) use ($request) {
                    $sub->where('nama_lengkap', 'like', '%'.$request->search.'%')
                        ->orWhere('nis', 'like', '%'.$request->search.'%');
                })
            )
            ->latest('deleted_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.santri.trash', compact('santri'));
    }

    public function restore($id)
    {
        $santri = Santri::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($santri) {
            $santri->restore();

            if ($santri->status !== 'aktif') {
                SantriTingkat::where('santri_id', $santri->id)
                    ->where('status', 'aktif')
                    ->update([
                        'status'          => $santri->status,
                        'tanggal_selesai' => now()->toDateString(),
                    ]);
            }
        });

        return back()->with('success', 'Data santri berhasil dipulihkan.');
    }

    public function forceDelete($id)
    {
        $santri = Santri::onlyTrashed()->findOrFail($id);

        try {
            DB::transaction(function () use ($santri) {
                foreach ($santri->orangTua as $ortu) {
                    if ($ortu->user) {
                        $ortu->user->forceDelete();
                    }
                }

                $santri->forceDelete();
            });
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus permanen: '.$e->getMessage());
        }

        return back()->with('success', 'Data santri berhasil dihapus permanen.');
    }
}