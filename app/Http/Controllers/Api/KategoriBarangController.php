<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriBarang;

class KategoriBarangController extends Controller
{
    /**
     * List all item categories.
     */
    public function index()
    {
        $categories = KategoriBarang::orderBy('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $categories,
        ]);
    }
}
