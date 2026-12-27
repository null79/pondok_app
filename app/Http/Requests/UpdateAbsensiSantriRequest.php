<?php

namespace App\Http\Requests;

use App\Models\AbsensiGuru;
use App\Models\Guru;
use App\Models\SantriTingkat;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAbsensiSantriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'absensi' => ['nullable', 'array'],
            'absensi.*.status' => ['required', 'in:hadir,sakit,izin,alpha'],
            'absensi.*.keterangan' => ['nullable', 'string', 'max:255'],
            'tambahan' => ['nullable', 'array'],
            'tambahan.*.santri_tingkat_id' => ['required_with:tambahan', 'exists:santri_tingkat,id'],
            'tambahan.*.status' => ['required_with:tambahan', 'in:hadir,sakit,izin,alpha'],
            'tambahan.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (empty($this->tambahan)) {
                return;
            }

            $absensiGuruId = $this->route('absensiGuruId') ?? $this->route('id');
            $guru = Guru::where('user_id', session('user_id'))->first();

            $absensiGuru = AbsensiGuru::with('jadwalMengajar.kurikulum')
                ->whereHas('jadwalMengajar', fn ($q) => $q->where('guru_id', $guru?->id))
                ->find($absensiGuruId);

            if (! $absensiGuru) {
                return;
            }

            $jadwal = $absensiGuru->jadwalMengajar;
            $validSantriIds = SantriTingkat::pesertaAktif(
                $jadwal->kurikulum->tingkat_diniyah_id,
                $jadwal->tahun_ajaran_id
            )->pluck('id')->map(fn ($id) => (int) $id)->toArray();

            foreach ($this->tambahan as $item) {
                $stId = (int) ($item['santri_tingkat_id'] ?? 0);
                if (! in_array($stId, $validSantriIds, true)) {
                    $validator->errors()->add(
                        'tambahan',
                        'Terdapat santri tambahan yang tidak aktif atau tidak valid untuk jadwal ini (ID: '.$stId.').'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'absensi.required' => 'Data absensi tidak boleh kosong.',
            'absensi.array' => 'Data absensi tidak valid.',
            'absensi.*.status.required' => 'Status kehadiran santri wajib dipilih.',
            'absensi.*.status.in' => 'Status kehadiran santri tidak valid.',
            'absensi.*.keterangan.max' => 'Keterangan santri maksimal 255 karakter.',
            'tambahan.*.santri_tingkat_id.required_with' => 'Data santri tambahan tidak lengkap.',
            'tambahan.*.santri_tingkat_id.exists' => 'Santri tambahan tidak ditemukan.',
            'tambahan.*.status.required_with' => 'Status kehadiran santri tambahan wajib dipilih.',
            'tambahan.*.status.in' => 'Status kehadiran santri tambahan tidak valid.',
            'tambahan.*.keterangan.max' => 'Keterangan santri tambahan maksimal 255 karakter.',
        ];
    }
}
