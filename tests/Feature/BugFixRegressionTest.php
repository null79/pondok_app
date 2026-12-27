<?php

namespace Tests\Feature;

use App\Models\AbsensiGuru;
use App\Models\AbsensiSantri;
use App\Models\Guru;
use App\Models\JadwalMengajar;
use App\Models\JenisUjian;
use App\Models\Kurikulum;
use App\Models\MataPelajaran;
use App\Models\Nilai;
use App\Models\Pendaftaran;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Role;
use App\Models\Santri;
use App\Models\SantriTingkat;
use App\Models\TahunAjaran;
use App\Models\TingkatDiniyah;
use App\Models\User;
use App\Models\YayasanInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BugFixRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_bug01_guru_absensi_rekap_returns_200(): void
    {
        $roleGuru = Role::firstOrCreate(['name' => 'guru'], ['description' => 'Guru']);
        $userGuru = User::factory()->create(['role_id' => $roleGuru->id]);
        Guru::create(['user_id' => $userGuru->id, 'nama_lengkap' => 'Ustadz Fauzan']);

        $response = $this->withSession([
            'user_id' => $userGuru->id,
            'user_role' => 'guru',
            'user_name' => $userGuru->full_name,
        ])->get(route('guru.absensi.rekap'));

        $response->assertStatus(200);
    }

    public function test_bug02_admin_santri_edit_view_renders_and_updates(): void
    {
        $roleAdmin = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Administrator']);
        $admin = User::factory()->create(['role_id' => $roleAdmin->id]);

        TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $tingkat = TingkatDiniyah::create(['nama_tingkat' => 'Ula 1', 'urutan' => 1, 'is_active' => true]);

        $santri = Santri::create([
            'nis' => '2026001',
            'nama_lengkap' => 'Ahmad Santri',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $session = [
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'user_name' => $admin->full_name,
        ];

        $response = $this->withSession($session)->get(route('admin.santri.edit', $santri->id));
        $response->assertStatus(200);
        $response->assertSee('Ahmad Santri');
        $response->assertSee($tingkat->nama_tingkat);

        $updateResponse = $this->withSession($session)->put(route('admin.santri.update', $santri->id), [
            'nis' => '2026001',
            'nama_lengkap' => 'Ahmad Santri Updated',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
            'tingkat_id' => $tingkat->id,
        ]);

        $updateResponse->assertRedirect(route('admin.santri.show', $santri->id));
        $this->assertDatabaseHas('santri', [
            'id' => $santri->id,
            'nama_lengkap' => 'Ahmad Santri Updated',
        ]);
    }

    public function test_bug04_homepage_uses_valid_route_prefixes_and_footer_logo_path(): void
    {
        $roleAdmin = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Administrator']);
        $author = User::factory()->create(['role_id' => $roleAdmin->id]);

        $catProgram = PostCategory::create(['name' => 'Program Unggulan', 'slug' => 'program-unggulan']);
        $catFasilitas = PostCategory::create(['name' => 'Fasilitas', 'slug' => 'fasilitas']);
        $catBerita = PostCategory::create(['name' => 'Berita', 'slug' => 'berita']);

        Post::create([
            'title' => 'Tahfidz Al-Quran',
            'slug' => 'tahfidz',
            'content' => 'Program tahfidz',
            'post_type' => 'post',
            'post_category_id' => $catProgram->id,
            'author_id' => $author->id,
            'published_at' => now(),
        ]);

        Post::create([
            'title' => 'Masjid Pondok',
            'slug' => 'masjid-pondok',
            'content' => 'Fasilitas masjid',
            'post_type' => 'post',
            'post_category_id' => $catFasilitas->id,
            'author_id' => $author->id,
            'published_at' => now(),
        ]);

        Post::create([
            'title' => 'Santri Raih Juara 1',
            'slug' => 'santri-raih-juara-1',
            'content' => 'Berita prestasi',
            'post_type' => 'post',
            'post_category_id' => $catBerita->id,
            'author_id' => $author->id,
            'published_at' => now(),
        ]);

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee(route('page.show', 'tahfidz'), false);
        $response->assertSee(route('page.show', 'santri-raih-juara-1'), false);
        $response->assertSee(route('category.list', 'fasilitas'), false);
        $response->assertSee(route('category.list', 'berita'), false);
        $response->assertSee('assets/logo_ponpes.png', false);
        $response->assertDontSee('asset/logo_ponpes.png', false);
    }

    public function test_bug05_admin_yayasan_textarea_does_not_double_escape_google_maps(): void
    {
        $roleAdmin = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Administrator']);
        $admin = User::factory()->create(['role_id' => $roleAdmin->id]);

        YayasanInfo::create([
            'nama_yayasan' => 'Ponpes Roudlotut Tullab',
            'google_maps' => '&lt;iframe src=&quot;https://www.google.com/maps/embed?pb=123&quot;&gt;&lt;/iframe&gt;',
        ]);

        $response = $this->withSession([
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'user_name' => $admin->full_name,
        ])->get(route('admin.yayasan.index'));

        $response->assertStatus(200);
        $response->assertDontSee('&amp;lt;iframe', false);
        $response->assertSee('&lt;iframe src=&quot;https://www.google.com/maps/embed?pb=123&quot;&gt;&lt;/iframe&gt;</textarea>', false);
    }

    private function setupAkademikContext(): array
    {
        $roleAdmin = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Administrator']);
        $roleGuru = Role::firstOrCreate(['name' => 'guru'], ['description' => 'Guru']);

        $admin = User::factory()->create(['role_id' => $roleAdmin->id]);
        $userGuru = User::factory()->create(['role_id' => $roleGuru->id]);
        $guru = Guru::create(['user_id' => $userGuru->id, 'nama_lengkap' => 'Ustadz Pengajar']);

        $tahunLama = TahunAjaran::create(['nama_tahun' => '2025/2026', 'is_active' => true]);
        $tingkat = TingkatDiniyah::create(['nama_tingkat' => 'Ula 1', 'urutan' => 1, 'is_active' => true]);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Fiqih', 'is_active' => true]);
        $jenisUjian = JenisUjian::create(['nama' => 'Ujian Harian', 'bobot' => 20]);

        $kurikulum = Kurikulum::create([
            'tahun_ajaran_id' => $tahunLama->id,
            'tingkat_diniyah_id' => $tingkat->id,
            'mata_pelajaran_id' => $mapel->id,
            'is_active' => true,
        ]);

        $jadwal = JadwalMengajar::create([
            'tahun_ajaran_id' => $tahunLama->id,
            'kurikulum_id' => $kurikulum->id,
            'guru_id' => $guru->id,
            'hari' => 'Senin',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:30:00',
            'is_active' => true,
        ]);

        $adminSession = [
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'user_name' => $admin->full_name,
        ];

        $guruSession = [
            'user_id' => $userGuru->id,
            'user_role' => 'guru',
            'user_name' => $userGuru->full_name,
        ];

        return compact(
            'admin', 'guru', 'tahunLama', 'tingkat', 'mapel',
            'jenisUjian', 'kurikulum', 'jadwal', 'adminSession', 'guruSession'
        );
    }

    public function test_bug03_and_bug09_dynamic_roles_and_ppdb_verifier_session(): void
    {
        $roleAdmin = Role::create(['id' => 1, 'name' => 'admin', 'description' => 'Administrator']);
        $roleWali = Role::create(['id' => 4, 'name' => 'wali', 'description' => 'Wali Santri']);
        $roleGuru = Role::create(['id' => 5, 'name' => 'guru', 'description' => 'Guru']);

        $admin = User::factory()->create(['role_id' => $roleAdmin->id]);
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);

        $session = [
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'user_name' => $admin->full_name,
        ];

        // Buat Guru saat role Guru memakai ID 5
        $this->withSession($session)->post(route('admin.guru.store'), [
            'nama_lengkap' => 'Ustadz Role Lima',
            'username' => 'ustadz_role5',
            'email' => 'role5@pondok.test',
            'password' => 'password123',
            'nip' => '19900101',
        ])->assertRedirect(route('admin.guru.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'role5@pondok.test',
            'role_id' => $roleGuru->id,
        ]);

        // Terima PPDB saat role Wali memakai ID 4 & cek diverifikasi_oleh
        Mail::fake();
        $pendaftaranTerima = Pendaftaran::create([
            'no_pendaftaran' => 'REG-TERIMA-01',
            'tahun_ajaran_id' => $tahun->id,
            'nama_lengkap' => 'Calon Santri Baru',
            'jenis_kelamin' => 'L',
            'email' => 'wali_role4@pondok.test',
            'status' => 'pending',
        ]);

        $this->withSession($session)->post(route('admin.ppdb.verify', $pendaftaranTerima->id), [
            'catatan' => 'Berkas valid',
        ])->assertRedirect(route('admin.ppdb.index'));

        $pendaftaranTerima->refresh();
        $this->assertEquals('diverifikasi', $pendaftaranTerima->status);
        $this->assertEquals($admin->id, $pendaftaranTerima->diverifikasi_oleh);
        $this->assertNotNull($pendaftaranTerima->diverifikasi_pada);
        $this->assertDatabaseHas('users', [
            'email' => 'wali_role4@pondok.test',
            'role_id' => $roleWali->id,
        ]);

        // Tolak PPDB & cek diverifikasi_oleh
        $pendaftaranTolak = Pendaftaran::create([
            'no_pendaftaran' => 'REG-TOLAK-01',
            'tahun_ajaran_id' => $tahun->id,
            'nama_lengkap' => 'Calon Santri Tolak',
            'jenis_kelamin' => 'P',
            'email' => 'tolak@pondok.test',
            'status' => 'pending',
        ]);

        $this->withSession($session)->post(route('admin.ppdb.reject', $pendaftaranTolak->id), [
            'catatan' => 'Berkas buram',
        ])->assertRedirect(route('admin.ppdb.index'));

        $pendaftaranTolak->refresh();
        $this->assertEquals('ditolak', $pendaftaranTolak->status);
        $this->assertEquals($admin->id, $pendaftaranTolak->diverifikasi_oleh);
        $this->assertNotNull($pendaftaranTolak->diverifikasi_pada);
    }

    public function test_bug07_retesting_santri_lulus_dan_trash_lintas_tahun_tidak_bisa_diabsen(): void
    {
        $ctx = $this->setupAkademikContext();

        $ismail = Santri::create([
            'nis' => '20240010',
            'nama_lengkap' => 'Ismail Hadrami',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);
        $stIsmail = SantriTingkat::create([
            'santri_id' => $ismail->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // 1. Tambah tahun ajaran 2026/2027 dan aktifkan (jadwal lama tetap aktif)
        $tahunBaru = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => false]);
        $this->withSession($ctx['adminSession'])
            ->patch(route('admin.tahun-ajaran.set-active', $tahunBaru->id));

        // 2. Edit Ismail menjadi Lulus di Ula 1
        $this->withSession($ctx['adminSession'])->put(route('admin.santri.update', $ismail->id), [
            'nis' => '20240010',
            'nama_lengkap' => 'Ismail Hadrami',
            'jenis_kelamin' => 'L',
            'status' => 'lulus',
            'tingkat_id' => $ctx['tingkat']->id,
        ])->assertRedirect(route('admin.santri.show', $ismail->id));

        $this->assertEquals('lulus', $stIsmail->fresh()->status);

        // 3. Pindahkan Ismail ke Trash
        $this->withSession($ctx['adminSession'])
            ->delete(route('admin.santri.destroy', $ismail->id));
        $this->assertSoftDeleted('santri', ['id' => $ismail->id]);

        // Form Isi Absensi tidak boleh memuat Ismail atau "Santri Terhapus"
        $formResponse = $this->withSession($ctx['guruSession'])
            ->get(route('guru.absensi.create', $ctx['jadwal']->id));
        $formResponse->assertStatus(200);
        $formResponse->assertDontSee('Ismail Hadrami');
        $formResponse->assertDontSee('Santri Terhapus');

        // Percobaan kirim POST absensi paksa untuk santri_tingkat_id Ismail harus ditolak
        $postResponse = $this->withSession($ctx['guruSession'])
            ->post(route('guru.absensi.store', $ctx['jadwal']->id), [
                'tanggal' => '2026-12-26',
                'status' => 'hadir',
                'absensi' => [
                    $stIsmail->id => ['status' => 'hadir'],
                ],
            ]);

        $postResponse->assertSessionHasErrors(['absensi']);
        $this->assertDatabaseMissing('absensi_santri', [
            'santri_tingkat_id' => $stIsmail->id,
        ]);
    }

    public function test_bug07_regression_keluar_tahun_sama_dan_absen_peserta_lain_aktif(): void
    {
        $ctx = $this->setupAkademikContext();

        $santriKeluar = Santri::create([
            'nis' => '2025001',
            'nama_lengkap' => 'Santri Keluar',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);
        $stKeluar = SantriTingkat::create([
            'santri_id' => $santriKeluar->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        $santriAktif = Santri::create([
            'nis' => '2025002',
            'nama_lengkap' => 'Santri Masih Aktif',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);
        $stAktif = SantriTingkat::create([
            'santri_id' => $santriAktif->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // Ubah status menjadi Keluar dalam tahun ajaran yang sama
        $this->withSession($ctx['adminSession'])->put(route('admin.santri.update', $santriKeluar->id), [
            'nis' => '2025001',
            'nama_lengkap' => 'Santri Keluar',
            'jenis_kelamin' => 'L',
            'status' => 'keluar',
            'tingkat_id' => $ctx['tingkat']->id,
        ]);

        $this->assertEquals('keluar', $stKeluar->fresh()->status);

        // Simpan absensi untuk peserta lain yang masih aktif
        $this->withSession($ctx['guruSession'])
            ->post(route('guru.absensi.store', $ctx['jadwal']->id), [
                'tanggal' => '2026-12-26',
                'status' => 'hadir',
                'absensi' => [
                    $stAktif->id => ['status' => 'hadir'],
                ],
            ])->assertRedirect(route('guru.absensi.index'));

        $this->assertDatabaseHas('absensi_santri', [
            'santri_tingkat_id' => $stAktif->id,
            'status' => 'hadir',
        ]);
        $this->assertDatabaseMissing('absensi_santri', [
            'santri_tingkat_id' => $stKeluar->id,
        ]);
    }

    public function test_bug08_retesting_edit_absensi_setelah_satu_santri_masuk_trash(): void
    {
        $ctx = $this->setupAkademikContext();

        $santri1 = Santri::create(['nis' => '2025011', 'nama_lengkap' => 'Santri Satu', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        $st1 = SantriTingkat::create([
            'santri_id' => $santri1->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        $santri2 = Santri::create(['nis' => '2025012', 'nama_lengkap' => 'Santri Dua', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        $st2 = SantriTingkat::create([
            'santri_id' => $santri2->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // Simpan absensi dua santri
        $this->withSession($ctx['guruSession'])
            ->post(route('guru.absensi.store', $ctx['jadwal']->id), [
                'tanggal' => '2026-12-20',
                'status' => 'hadir',
                'absensi' => [
                    $st1->id => ['status' => 'hadir'],
                    $st2->id => ['status' => 'hadir'],
                ],
            ]);

        $absensiGuru = AbsensiGuru::firstOrFail();
        $as1 = AbsensiSantri::where('santri_tingkat_id', $st1->id)->firstOrFail();
        $as2 = AbsensiSantri::where('santri_tingkat_id', $st2->id)->firstOrFail();

        // Admin ubah Santri 1 ke Keluar lalu pindahkan ke Trash
        $santri1->update(['status' => 'keluar']);
        $santri1->delete();

        // Buka Edit Absensi -> harus HTTP 200 & menampilkan riwayat Santri Satu dalam mode read-only
        $editResponse = $this->withSession($ctx['guruSession'])
            ->get(route('guru.absensi.edit-santri', $absensiGuru->id));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('Santri Satu');
        $editResponse->assertSee('Read-only');
        $editResponse->assertSee('Santri Dua');

        // Simpan koreksi peserta kedua (Santri Dua -> izin), pastikan data Santri Satu tetap terjaga
        $this->withSession($ctx['guruSession'])
            ->put(route('guru.absensi.update-santri', $absensiGuru->id), [
                'absensi' => [
                    $as1->id => ['status' => 'alpha'], // tidak boleh mengubah santri di Trash
                    $as2->id => ['status' => 'izin', 'keterangan' => 'Acara keluarga'],
                ],
            ])->assertRedirect(route('guru.absensi.rekap', ['jadwal_id' => $ctx['jadwal']->id]));

        $this->assertEquals('hadir', $as1->fresh()->status);
        $this->assertEquals('izin', $as2->fresh()->status);
    }

    public function test_bug08_regression_input_nilai_rekap_dan_daftar_santri_saat_kelas_kosong(): void
    {
        $ctx = $this->setupAkademikContext();

        $ismail = Santri::create(['nis' => '20240010', 'nama_lengkap' => 'Ismail Hadrami', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        SantriTingkat::create([
            'santri_id' => $ismail->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // Ganti tahun ajaran, luluskan Ismail, lalu pindahkan ke Trash (sehingga kelas kosong)
        $tahunBaru = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => false]);
        $this->withSession($ctx['adminSession'])->patch(route('admin.tahun-ajaran.set-active', $tahunBaru->id));
        $this->withSession($ctx['adminSession'])->put(route('admin.santri.update', $ismail->id), [
            'nis' => '20240010',
            'nama_lengkap' => 'Ismail Hadrami',
            'jenis_kelamin' => 'L',
            'status' => 'lulus',
            'tingkat_id' => $ctx['tingkat']->id,
        ]);
        $ismail->delete();

        // Buka Daftar Santri, Input Nilai, dan Rekap Nilai -> seluruhnya wajib HTTP 200
        $this->withSession($ctx['guruSession'])
            ->get(route('guru.santri.index'))
            ->assertStatus(200)
            ->assertDontSee('Ismail Hadrami');

        $this->withSession($ctx['guruSession'])
            ->get(route('guru.nilai.create', [
                'jadwal_id' => $ctx['jadwal']->id,
                'jenis_ujian_id' => $ctx['jenisUjian']->id,
                'tanggal_ujian' => '2026-12-03',
            ]))
            ->assertStatus(200)
            ->assertSee('Belum ada santri di tingkat ini.');

        $this->withSession($ctx['guruSession'])
            ->get(route('guru.nilai.rekap', ['jadwal_id' => $ctx['jadwal']->id]))
            ->assertStatus(200);
    }

    public function test_bug12_retesting_dua_tanggal_jenis_ujian_sama_dihitung_rata_rata_di_rekap(): void
    {
        $ctx = $this->setupAkademikContext();

        $ismail = Santri::create(['nis' => '20240010', 'nama_lengkap' => 'Ismail Hadrami', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        $st = SantriTingkat::create([
            'santri_id' => $ismail->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // Tanggal 1 Des 2026 = 60, Tanggal 2 Des 2026 = 100 pada Ujian Harian (bobot 20%)
        $this->withSession($ctx['guruSession'])->post(route('guru.nilai.store'), [
            'jadwal_id' => $ctx['jadwal']->id,
            'jenis_ujian_id' => $ctx['jenisUjian']->id,
            'tanggal_ujian' => '2026-12-01',
            'nilai' => [$st->id => 60],
        ])->assertRedirect(route('guru.nilai.index'));

        $this->withSession($ctx['guruSession'])->post(route('guru.nilai.store'), [
            'jadwal_id' => $ctx['jadwal']->id,
            'jenis_ujian_id' => $ctx['jenisUjian']->id,
            'tanggal_ujian' => '2026-12-02',
            'nilai' => [$st->id => 100],
        ])->assertRedirect(route('guru.nilai.index'));

        $this->assertDatabaseCount('nilai', 2);

        // Rata-rata = (60 + 100) / 2 = 80.00 (B), Nilai Akhir = 80 * 20% = 16
        $rekapResponse = $this->withSession($ctx['guruSession'])
            ->get(route('guru.nilai.rekap', ['jadwal_id' => $ctx['jadwal']->id]));

        $rekapResponse->assertStatus(200);
        $rekapResponse->assertSee('80.00');
        $rekapResponse->assertSee('Rata-rata (2x)');
        $rekapResponse->assertSee('01/12/2026: 60.00');
        $rekapResponse->assertSee('02/12/2026: 100.00');
        $rekapResponse->assertSee('16');
    }

    public function test_bug12_regression_ubah_nilai_tanggal_sama_tidak_ganda_serta_nilai_0_dan_100(): void
    {
        $ctx = $this->setupAkademikContext();

        $santri = Santri::create(['nis' => '2025099', 'nama_lengkap' => 'Santri Uji Nilai', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        $st = SantriTingkat::create([
            'santri_id' => $santri->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // Simpan nilai 0 lalu ubah menjadi 100 pada tanggal yang sama
        $this->withSession($ctx['guruSession'])->post(route('guru.nilai.store'), [
            'jadwal_id' => $ctx['jadwal']->id,
            'jenis_ujian_id' => $ctx['jenisUjian']->id,
            'tanggal_ujian' => '2026-12-10',
            'nilai' => [$st->id => 0],
        ])->assertRedirect(route('guru.nilai.index'));

        $this->assertDatabaseCount('nilai', 1);
        $this->assertEquals(0.0, (float) Nilai::first()->nilai);

        $this->withSession($ctx['guruSession'])->post(route('guru.nilai.store'), [
            'jadwal_id' => $ctx['jadwal']->id,
            'jenis_ujian_id' => $ctx['jenisUjian']->id,
            'tanggal_ujian' => '2026-12-10',
            'nilai' => [$st->id => 100],
        ])->assertRedirect(route('guru.nilai.index'));

        $this->assertDatabaseCount('nilai', 1);
        $this->assertEquals(100.0, (float) Nilai::first()->nilai);
    }

    public function test_bug13_retesting_and_regression_sqlite_jadwal_absensi_nilai_dan_urutan_hari(): void
    {
        $ctx = $this->setupAkademikContext();

        $mapelJumat = MataPelajaran::create(['nama_mapel' => 'Akhlak Jumat', 'is_active' => true]);
        $mapelRabu = MataPelajaran::create(['nama_mapel' => 'Nahwu Rabu', 'is_active' => true]);

        $kurJumat = Kurikulum::create([
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_diniyah_id' => $ctx['tingkat']->id,
            'mata_pelajaran_id' => $mapelJumat->id,
            'is_active' => true,
        ]);
        $kurRabu = Kurikulum::create([
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_diniyah_id' => $ctx['tingkat']->id,
            'mata_pelajaran_id' => $mapelRabu->id,
            'is_active' => true,
        ]);

        // Tambah jadwal dengan urutan acak (Jumat lalu Rabu; Senin = Fiqih sudah ada)
        JadwalMengajar::create([
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'kurikulum_id' => $kurJumat->id,
            'guru_id' => $ctx['guru']->id,
            'hari' => 'Jumat',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:30:00',
            'is_active' => true,
        ]);
        JadwalMengajar::create([
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'kurikulum_id' => $kurRabu->id,
            'guru_id' => $ctx['guru']->id,
            'hari' => 'Rabu',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:30:00',
            'is_active' => true,
        ]);

        $santri = Santri::create(['nis' => '2025777', 'nama_lengkap' => 'Santri Jadwal', 'jenis_kelamin' => 'L', 'status' => 'aktif']);
        $st = SantriTingkat::create([
            'santri_id' => $santri->id,
            'tahun_ajaran_id' => $ctx['tahunLama']->id,
            'tingkat_id' => $ctx['tingkat']->id,
            'tanggal_mulai' => '2025-07-15',
            'status' => 'aktif',
        ]);

        // 1. Admin Jadwal Mengajar: HTTP 200 & urutan Senin -> Rabu -> Jumat
        $this->withSession($ctx['adminSession'])
            ->get(route('admin.jadwal-mengajar.index'))
            ->assertStatus(200)
            ->assertSeeInOrder(['Fiqih', 'Nahwu Rabu', 'Akhlak Jumat']);

        // 2. Guru Absensi & Nilai: HTTP 200 & urutan Senin -> Rabu -> Jumat
        $this->withSession($ctx['guruSession'])
            ->get(route('guru.absensi.index'))
            ->assertStatus(200)
            ->assertSeeInOrder(['Fiqih', 'Nahwu Rabu', 'Akhlak Jumat']);

        $this->withSession($ctx['guruSession'])
            ->get(route('guru.nilai.index'))
            ->assertStatus(200)
            ->assertSeeInOrder(['Fiqih', 'Nahwu Rabu', 'Akhlak Jumat']);

        // 3. Simpan absensi lalu ikuti redirect ke halaman tujuan (/guru/absensi) -> HTTP 200 & 1 catatan per peserta
        $this->followingRedirects()
            ->withSession($ctx['guruSession'])
            ->post(route('guru.absensi.store', $ctx['jadwal']->id), [
                'tanggal' => '2026-12-27',
                'status' => 'hadir',
                'absensi' => [
                    $st->id => ['santri_tingkat_id' => $st->id, 'status' => 'hadir'],
                ],
            ])
            ->assertStatus(200)
            ->assertSee('Absensi berhasil disimpan');

        $this->assertDatabaseCount('absensi_santri', 1);
    }
}

