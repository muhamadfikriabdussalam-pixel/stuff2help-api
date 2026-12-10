<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BarangDonasi;
use App\Models\MatchingBarang;
use App\Models\PermintaanBarang;
use App\Services\SmartMatchingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatchingBarangController extends Controller
{
    protected $smartMatchingService;

    public function __construct(
        SmartMatchingService $smartMatchingService
    ) {
        $this->smartMatchingService = $smartMatchingService;
    }

    /**
     * Generate Matching
     */
    public function generate()
    {
        $result = $this->smartMatchingService->generate();

        if (!$result['success']) {
            return response()->json([
                'status' => 'error',
                'message' => $result['message']
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Matching berhasil dibuat',
            'total_generated' => $result['total_generated']
        ]);
    }

    /**
     * List Matching
     */
    public function index(Request $request)
    {
        $query = MatchingBarang::with([
            'barang.donatur',
            'barang.kategori',
            'permintaan.penerima',
            'permintaan.kategori',
        ])->latest();

        if ($request->filled('status') && $request->status !== 'Semua') {
            $query->where('status', $request->status);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $data = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    /**
     * Detail Matching
     */
    public function show(MatchingBarang $matchingBarang)
    {
        return response()->json([
            'status' => 'success',
            'data' => $matchingBarang->load([
                'barang.donatur',
                'barang.kategori',
                'permintaan.penerima',
                'permintaan.kategori',
            ])
        ]);
    }

    /**
     * Approve Matching
     */
    public function approve(MatchingBarang $matchingBarang)
    {
        DB::beginTransaction();

        try {
            $lockedMatching = MatchingBarang::whereKey($matchingBarang->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMatching->status !== 'Direkomendasikan') {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Matching sudah diproses dengan status: ' . $lockedMatching->status
                ], 422);
            }

            $barang = BarangDonasi::whereKey($lockedMatching->barang_id)
                ->lockForUpdate()
                ->firstOrFail();

            $permintaan = PermintaanBarang::whereKey($lockedMatching->permintaan_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($barang->jumlah_tersedia < $lockedMatching->jumlah_rekomendasi) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Stok barang tersedia tidak mencukupi untuk matching ini'
                ], 422);
            }

            $sisaKebutuhan = $permintaan->jumlah - $permintaan->jumlah_terpenuhi;
            if ($lockedMatching->jumlah_rekomendasi > $sisaKebutuhan) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Jumlah rekomendasi melebihi sisa kebutuhan permintaan'
                ], 422);
            }

            $lockedMatching->update(['status' => 'Disetujui']);
            $barang->update(['status' => 'Tercocokkan']);

            $permintaan->jumlah_terpenuhi += $lockedMatching->jumlah_rekomendasi;
            $permintaan->status = $permintaan->jumlah_terpenuhi >= $permintaan->jumlah
                ? 'Terpenuhi'
                : 'Aktif';
            $permintaan->save();

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Matching disetujui',
                'data' => $lockedMatching->fresh()->load([
                    'barang.donatur',
                    'permintaan.penerima',
                ])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject Matching
     */
    public function reject(MatchingBarang $matchingBarang)
    {
        if ($matchingBarang->status !== 'Direkomendasikan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Matching sudah diproses dengan status: ' . $matchingBarang->status
            ], 422);
        }

        $matchingBarang->update(['status' => 'Ditolak']);

        return response()->json([
            'status' => 'success',
            'message' => 'Matching ditolak',
            'data' => $matchingBarang->fresh()
        ]);
    }
}