<?php

namespace Database\Seeders;

use App\Models\KategoriBarang;
use Illuminate\Database\Seeder;

class KategoriBarangSeeder extends Seeder
{
    /**
     * Seed default item categories used across donations and requests.
     */
    public function run(): void
    {
        $categories = [
            ['nama_kategori' => 'Pakaian', 'deskripsi' => 'Pakaian layak pakai, jaket, sepatu, dan perlengkapan sandang'],
            ['nama_kategori' => 'Buku', 'deskripsi' => 'Buku pelajaran, buku bacaan, dan alat tulis'],
            ['nama_kategori' => 'Elektronik', 'deskripsi' => 'Perangkat elektronik fungsional dan aksesoris'],
            ['nama_kategori' => 'Sembako & Makanan', 'deskripsi' => 'Bahan pangan tahan lama dan kebutuhan pokok'],
            ['nama_kategori' => 'Kesehatan & Bayi', 'deskripsi' => 'Perlengkapan kesehatan, kebersihan, dan kebutuhan bayi'],
            ['nama_kategori' => 'Perlengkapan Rumah', 'deskripsi' => 'Peralatan rumah tangga dan perlengkapan tidur'],
        ];

        foreach ($categories as $category) {
            KategoriBarang::firstOrCreate(
                ['nama_kategori' => $category['nama_kategori']],
                ['deskripsi' => $category['deskripsi']]
            );
        }
    }
}
