<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermintaanBarangRequest;
use App\Http\Requests\UpdatePermintaanBarangRequest;
use App\Models\PermintaanBarang;
use Illuminate\Http\Request;

class PermintaanBarangController extends Controller
{
    /**
     * List permintaan barang (mendukung filter status & mine)
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = PermintaanBarang::with(['penerima', 'kategori']);

        if ($user->role === 'Penerima' && $request->boolean('mine', true)) {
            $query->where('penerima_id', $user->id);
        }

        if ($request->filled('status')) {
            if ($request->status !== 'Semua') {
                $query->where('status', $request->status);
            }
        } elseif ($user->role !== 'Admin' && $user->role !== 'Penerima') {
            $query->where('status', 'Aktif');
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $data = $query->latest()->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    /**
     * Simpan permintaan baru (Penerima atau Admin)
     */
    public function store(StorePermintaanBarangRequest $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['Penerima', 'Admin'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Hanya Penerima atau Admin yang dapat membuat permintaan'
            ], 403);
        }

        $validated = $request->validated();

        $permintaan = PermintaanBarang::create([
            'penerima_id' => $user->id,
            'kategori_id' => $validated['kategori_id'],
            'judul_permintaan' => $validated['judul_permintaan'],
            'jumlah' => $validated['jumlah'],
            'jumlah_terpenuhi' => 0,
            'deskripsi' => $validated['deskripsi'] ?? null,
            'prioritas' => $validated['prioritas'],
            'status' => 'Aktif',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Permintaan berhasil dibuat',
            'data' => $permintaan->load(['penerima', 'kategori'])
        ], 201);
    }

    /**
     * Detail permintaan
     */
    public function show(Request $request, PermintaanBarang $permintaanBarang)
    {
        $user = $request->user();
        if (
            $user->role !== 'Admin' &&
            $permintaanBarang->penerima_id !== $user->id &&
            $permintaanBarang->status !== 'Aktif'
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke permintaan ini'
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $permintaanBarang->load([
                'penerima',
                'kategori'
            ])
        ]);
    }

    /**
     * Update permintaan
     */
    public function update(
        UpdatePermintaanBarangRequest $request,
        PermintaanBarang $permintaanBarang
    ) {
        $user = $request->user();

        if (
            $user->role !== 'Admin'
            &&
            $user->id !== $permintaanBarang->penerima_id
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke permintaan ini'
            ], 403);
        }

        $validated = $request->validated();
        if (isset($validated['jumlah']) && $validated['jumlah'] < $permintaanBarang->jumlah_terpenuhi) {
            return response()->json([
                'status' => 'error',
                'message' => 'Jumlah permintaan tidak boleh lebih kecil dari jumlah yang sudah terpenuhi (' . $permintaanBarang->jumlah_terpenuhi . ')'
            ], 422);
        }

        if (isset($validated['jumlah']) && !isset($validated['status'])) {
            $validated['status'] = $validated['jumlah'] <= $permintaanBarang->jumlah_terpenuhi
                ? 'Terpenuhi'
                : 'Aktif';
        }

        $permintaanBarang->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Permintaan berhasil diperbarui',
            'data' => $permintaanBarang->fresh()->load(['penerima', 'kategori'])
        ]);
    }

    /**
     * Hapus permintaan
     */
    public function destroy(
        Request $request,
        PermintaanBarang $permintaanBarang
    ) {
        $user = $request->user();

        if (
            $user->role !== 'Admin'
            &&
            $user->id !== $permintaanBarang->penerima_id
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke permintaan ini'
            ], 403);
        }

        $permintaanBarang->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Permintaan berhasil dihapus'
        ]);
    }
}