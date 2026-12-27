<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SantriTingkat extends Model
{
    use SoftDeletes;

    protected $table = 'santri_tingkat';

    protected $fillable = [
        'santri_id', 'tahun_ajaran_id', 'tingkat_id',
        'tanggal_mulai', 'tanggal_selesai', 'status',
    ];

    protected $casts = [
        'tanggal_mulai'   => 'date',
        'tanggal_selesai' => 'date',
    ];

    public function santri()
    {
        return $this->belongsTo(Santri::class);
    }

    public function tahunAjaran()
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    public function tingkat()
    {
        return $this->belongsTo(TingkatDiniyah::class, 'tingkat_id');
    }

    public function absensiSantri()
    {
        return $this->hasMany(AbsensiSantri::class);
    }

    /**
     * Filter peserta kelas yang masih aktif pada tingkat & tahun ajaran terkait,
     * memiliki profil santri berstatus aktif, dan tidak berada di Trash (soft delete).
     */
    public function scopePesertaAktif($query, $tingkatId, $tahunAjaranId = null)
    {
        return $query->where('tingkat_id', $tingkatId)
            ->when($tahunAjaranId !== null, function ($q) use ($tahunAjaranId) {
                if (is_iterable($tahunAjaranId)) {
                    $q->whereIn('tahun_ajaran_id', $tahunAjaranId);
                } else {
                    $q->where('tahun_ajaran_id', $tahunAjaranId);
                }
            })
            ->where('status', 'aktif')
            ->whereHas('santri', fn ($q) => $q->where('status', 'aktif'));
    }
}