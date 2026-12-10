<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_donatur_can_redeem_active_voucher_and_authorization_is_enforced(): void
    {
        $donatur = User::factory()->create(['role' => 'Donatur', 'poin' => 50]);
        $driver = User::factory()->create(['role' => 'Driver', 'poin' => 0]);

        $activeVoucher = Voucher::create([
            'nama_voucher' => 'Voucher Sembako',
            'deskripsi' => 'Potongan belanja',
            'poin_dibutuhkan' => 20,
            'stok' => 2,
            'status' => 'Aktif',
        ]);

        $inactiveVoucher = Voucher::create([
            'nama_voucher' => 'Voucher Lama',
            'deskripsi' => 'Nonaktif',
            'poin_dibutuhkan' => 10,
            'stok' => 5,
            'status' => 'Nonaktif',
        ]);

        // Non-admin cannot view inactive voucher details
        $this->actingAs($donatur)->getJson("/api/voucher/{$inactiveVoucher->id}")->assertStatus(404);

        // Driver/Penerima cannot access reward-points or penukaran-poin
        $this->actingAs($driver)->getJson('/api/reward-points')->assertStatus(403);
        $this->actingAs($driver)->getJson('/api/penukaran-poin')->assertStatus(403);

        // Redeem succeeds atomically
        $this->actingAs($donatur)->postJson('/api/voucher/redeem', [
            'voucher_id' => $activeVoucher->id,
        ])->assertStatus(201);

        $this->assertEquals(30, $donatur->fresh()->poin);
        $this->assertEquals(1, $activeVoucher->fresh()->stok);
    }
}
