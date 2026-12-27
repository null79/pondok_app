<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class JadwalMengajar extends Model
{
    use SoftDeletes;

    protected $table = 'jadwal_mengajar';

    protected $fillable = [
        'tahun_ajaran_id', 'kurikulum_id', 'guru_id',
        'hari', 'jam_mulai', 'jam_selesai',
        'ruangan', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function tahunAjaran()
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    public function kurikulum()
    {
        return $this->belongsTo(Kurikulum::class)->with([
            'tingkatDiniyah', 'mataPelajaran'
        ]);
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class);
    }

    public function absensiGuru()
    {
        return $this->hasMany(AbsensiGuru::class);
    }

    /**
     * Urutkan jadwal berdasarkan urutan hari Senin s.d. Minggu (kompatibel MariaDB/MySQL & SQLite).
     */
    public function scopeOrderByHari($query)
    {
        return $query->orderByRaw("CASE hari
            WHEN 'Senin' THEN 1
            WHEN 'Selasa' THEN 2
            WHEN 'Rabu' THEN 3
            WHEN 'Kamis' THEN 4
            WHEN 'Jumat' THEN 5
            WHEN 'Sabtu' THEN 6
            WHEN 'Minggu' THEN 7
            ELSE 8
        END");
    }
}