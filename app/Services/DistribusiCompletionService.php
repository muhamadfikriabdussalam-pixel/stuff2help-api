<?php

namespace App\Services;

use App\Models\BarangDonasi;
use App\Models\Distribusi;
use Illuminate\Support\Facades\DB;

class DistribusiCompletionService
{
    public function __construct(
        protected RewardPointService $rewardPointService
    ) {
    }

    /**
     * Transition a distribution to Selesai, update item stock counters/status,
     * and award reward points to the donor idempotently.
     */
    public function complete(Distribusi $distribusi): Distribusi
    {
        return DB::transaction(function () use ($distribusi) {
            /** @var Distribusi $lockedDistribusi */
            $lockedDistribusi = Distribusi::whereKey($distribusi->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasAlreadyCompleted = $lockedDistribusi->status === 'Selesai';

            if (!$wasAlreadyCompleted) {
                $lockedDistribusi->update(['status' => 'Selesai']);

                /** @var BarangDonasi|null $barang */
                $barang = BarangDonasi::whereKey($lockedDistribusi->barang_id)
                    ->lockForUpdate()
                    ->first();

                if ($barang) {
                    $qty = min($lockedDistribusi->jumlah_disalurkan, $barang->jumlah_tersedia);
                    if ($qty > 0) {
                        $newTersedia = $barang->jumlah_tersedia - $qty;
                        $newTerdistribusi = $barang->jumlah_terdistribusi + $qty;

                        $barang->update([
                            'jumlah_tersedia' => $newTersedia,
                            'jumlah_terdistribusi' => $newTerdistribusi,
                            'status' => $newTersedia === 0 ? 'Selesai' : 'Menunggu Pencocokkan',
                        ]);
                    }
                }
            }

            $fresh = $lockedDistribusi->fresh();
            $this->rewardPointService->generateFromDistribusi($fresh);

            return $fresh;
        });
    }
}
