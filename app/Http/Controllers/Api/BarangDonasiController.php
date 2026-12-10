<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBarangDonasiRequest;
use App\Http\Requests\UpdateBarangDonasiRequest;
use App\Models\BarangDonasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BarangDonasiController extends Controller
{
    private function extractPublicStoragePath(?string $urlOrPath): ?string
    {
        if (!$urlOrPath) {
            return null;
        }

        $path = parse_url($urlOrPath, PHP_URL_PATH) ?: $urlOrPath;
        $prefix = '/storage/';
        if (str_contains($path, $prefix)) {
            $path = substr($path, strpos($path, $prefix) + strlen($prefix));
        }

        return ltrim($path, '/');
    }

    /**
     * List Barang (Donatur melihat miliknya sendiri, Admin melihat semua)
     * Mendukung filter bulan & tahun (opsional) via query parameter month & year.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, ['Admin', 'Donatur'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden'
            ], 403);
        }

        // Query dasar dengan relasi
        $query = BarangDonasi::with(['donatur', 'kategori', 'distribusi']);

        // Filter berdasarkan bulan & tahun (opsional)
        if ($request->filled('month') && $request->filled('year')) {
            $month = (int) $request->input('month');
            $year  = (int) $request->input('year');
            $query->whereMonth('created_at', $month)
                  ->whereYear('created_at', $year);
        }

        if ($user->role !== 'Admin') {
            $query->where('donatur_id', $user->id);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $data = $query->latest()->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    /**
     * Simpan Barang Donasi (menyertakan jumlah stok awal)
     */
    public function store(StoreBarangDonasiRequest $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['Donatur', 'Admin'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Hanya Donatur atau Admin yang dapat menambah barang donasi'
            ], 403);
        }

        $validated = $request->validated();

        $fotoUrl = null;
        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $filename = Str::random(40) . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('barang', $filename, 'public');
            $fotoUrl = Storage::url($path);
        } else {
            $fotoUrl = $validated['foto_url'] ?? null;
        }

        $barang = BarangDonasi::create([
            'donatur_id' => $user->id,
            'kategori_id' => $validated['kategori_id'],
            'nama_barang' => $validated['nama_barang'],
            'deskripsi' => $validated['deskripsi'] ?? null,
            'foto_url' => $fotoUrl,
            'kondisi' => $validated['kondisi'],
            'status' => 'Menunggu Pencocokkan',
            'jumlah' => $validated['jumlah'],
            'jumlah_tersedia' => $validated['jumlah'],
            'jumlah_terdistribusi' => 0,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil ditambahkan',
            'data' => $barang
        ], 201);
    }

    /**
     * Detail Barang Donasi
     */
    public function show(Request $request, BarangDonasi $barangDonasi)
    {
        $user = $request->user();

        if ($user->role === 'Donatur' && $barangDonasi->donatur_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke barang ini'
            ], 403);
        }

        if ($user->role === 'Driver') {
            $assigned = $barangDonasi->distribusi()->where('driver_id', $user->id)->exists();
            if (!$assigned) {
                return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
            }
        }

        if ($user->role === 'Penerima') {
            $related = $barangDonasi->distribusi()
                ->whereHas('permintaan', fn ($q) => $q->where('penerima_id', $user->id))
                ->exists();
            if (!$related) {
                return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $barangDonasi->load(['donatur', 'kategori', 'distribusi'])
        ]);
    }

    /**
     * Update Barang Donasi (hanya pemilik donasi atau admin yang boleh)
     */
    public function update(UpdateBarangDonasiRequest $request, BarangDonasi $barangDonasi)
    {
        $user = $request->user();

        if ($user->role !== 'Admin' && $user->id !== $barangDonasi->donatur_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke barang ini'
            ], 403);
        }

        $fotoUrl = $request->has('foto_url') ? $request->foto_url : $barangDonasi->foto_url;
        if ($request->hasFile('foto')) {
            $oldPath = $this->extractPublicStoragePath($barangDonasi->foto_url);
            if ($oldPath && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
            $file = $request->file('foto');
            $filename = Str::random(40) . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('barang', $filename, 'public');
            $fotoUrl = Storage::url($path);
        }

        $barangDonasi->update([
            'kategori_id' => $request->kategori_id ?? $barangDonasi->kategori_id,
            'nama_barang' => $request->nama_barang ?? $barangDonasi->nama_barang,
            'deskripsi' => $request->has('deskripsi') ? $request->deskripsi : $barangDonasi->deskripsi,
            'foto_url' => $fotoUrl,
            'kondisi' => $request->kondisi ?? $barangDonasi->kondisi,
            'status' => ($user->role === 'Admin' && $request->filled('status'))
                ? $request->status
                : $barangDonasi->status,
        ]);

        $barangDonasi->load(['donatur', 'kategori', 'distribusi']);

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil diperbarui',
            'data' => $barangDonasi
        ]);
    }

    /**
     * Hapus Barang Donasi
     */
    public function destroy(Request $request, BarangDonasi $barangDonasi)
    {
        $user = $request->user();

        if ($user->role !== 'Admin' && $user->id !== $barangDonasi->donatur_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Anda tidak memiliki akses ke barang ini'
            ], 403);
        }

        $oldPath = $this->extractPublicStoragePath($barangDonasi->foto_url);
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $barangDonasi->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil dihapus'
        ]);
    }
}