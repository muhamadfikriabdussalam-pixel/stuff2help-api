<?php

namespace Tests\Feature;

use App\Models\KategoriBarang;
use App\Models\User;
use Database\Seeders\KategoriBarangSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EndToEndDistributionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_donation_matching_distribution_qr_points_and_rating_flow(): void
    {
        Storage::fake('public');
        $this->seed(KategoriBarangSeeder::class);

        $kategori = KategoriBarang::firstOrFail();
        $admin = User::factory()->create(['role' => 'Admin']);
        $donatur = User::factory()->create(['role' => 'Donatur', 'poin' => 0]);
        $penerima = User::factory()->create(['role' => 'Penerima']);
        $driver = User::factory()->create(['role' => 'Driver', 'rating' => 0]);

        // 1. Kategori endpoint
        $this->actingAs($donatur)->getJson('/api/kategori')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // 2. Donatur creates BarangDonasi
        $barangRes = $this->actingAs($donatur)->postJson('/api/barang-donasi', [
            'kategori_id' => $kategori->id,
            'nama_barang' => 'Jaket Musim Dingin',
            'deskripsi' => 'Masih sangat bagus',
            'kondisi' => 'Baik',
            'jumlah' => 5,
        ])->assertStatus(201);

        $barangId = $barangRes->json('data.id');

        // 3. Penerima creates PermintaanBarang
        $permintaanRes = $this->actingAs($penerima)->postJson('/api/permintaan-barang', [
            'kategori_id' => $kategori->id,
            'judul_permintaan' => 'Butuh Jaket',
            'jumlah' => 3,
            'prioritas' => 'Tinggi',
        ])->assertStatus(201);

        $permintaanId = $permintaanRes->json('data.id');

        // 4. Admin generates & approves matching
        $this->actingAs($admin)->postJson('/api/matching/generate')
            ->assertStatus(200)
            ->assertJsonPath('total_generated', 1);

        $matchingList = $this->actingAs($admin)->getJson('/api/matching')
            ->assertStatus(200)
            ->assertJsonPath('data.data.0.barang.donatur.id', $donatur->id)
            ->assertJsonPath('data.data.0.permintaan.penerima.id', $penerima->id);

        $matchingId = $matchingList->json('data.data.0.id');

        $this->actingAs($admin)->putJson("/api/matching/{$matchingId}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Disetujui');

        // Double approve blocked
        $this->actingAs($admin)->putJson("/api/matching/{$matchingId}/approve")
            ->assertStatus(422);

        // 5. Admin creates distribution without driver first, then assigns driver
        $distRes = $this->actingAs($admin)->postJson('/api/distribusi', [
            'matching_id' => $matchingId,
            'tanggal_pickup' => '2026-12-10',
            'tanggal_pengiriman' => '2026-12-11',
            'jumlah_disalurkan' => 3,
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'Menunggu Driver');

        $distribusiId = $distRes->json('data.id');

        $this->actingAs($admin)->putJson("/api/distribusi/{$distribusiId}", [
            'driver_id' => $driver->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'Driver Ditugaskan');

        // 6. Driver starts pickup & delivery
        $this->actingAs($driver)->postJson('/api/tracking/start-pickup', [
            'distribusi_id' => $distribusiId,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'waktu_lokasi' => now()->toIso8601String(),
        ])->assertStatus(200);

        $this->actingAs($driver)->postJson('/api/tracking/start-delivery', [
            'distribusi_id' => $distribusiId,
            'latitude' => -6.21,
            'longitude' => 106.82,
            'waktu_lokasi' => now()->toIso8601String(),
        ])->assertStatus(200);

        // 7. Driver uploads proof -> auto-generates qr_token on distribusi
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $buktiRes = $this->actingAs($driver)->post('/api/bukti-pengiriman', [
            'distribusi_id' => $distribusiId,
            'foto_bukti' => UploadedFile::fake()->createWithContent('proof.png', $tinyPng),
            'nama_penerima' => 'Penerima Langsung',
            'waktu_serah_terima' => now()->toIso8601String(),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $qrToken = $buktiRes->json('qr_token');
        $this->assertNotEmpty($qrToken);

        // 8. Penerima verifies QR -> status Selesai, points awarded, stock updated
        $this->actingAs($penerima)->postJson('/api/qr/verify', [
            'qr_token' => $qrToken,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'Selesai');

        $this->assertDatabaseHas('barang_donasi', [
            'id' => $barangId,
            'jumlah_tersedia' => 2,
            'jumlah_terdistribusi' => 3,
            'status' => 'Menunggu Pencocokkan',
        ]);

        $this->assertEquals(3, $donatur->fresh()->poin);

        // 9. Penerima rates Driver -> driver rating updated, no duplicate points
        $this->actingAs($penerima)->postJson('/api/rating-driver', [
            'distribusi_id' => $distribusiId,
            'rating' => 5,
            'ulasan' => 'Cepat dan ramah',
        ])->assertStatus(201);

        $this->assertEquals(5.0, $driver->fresh()->rating);
        $this->assertEquals(3, $donatur->fresh()->poin);

        // 10. Penerima dashboard reflects received total & completed list
        $this->actingAs($penerima)->getJson('/api/dashboard/penerima')
            ->assertStatus(200)
            ->assertJsonPath('data.total_barang_diterima', 3)
            ->assertJsonCount(1, 'data.distribusi_selesai');
    }
}
