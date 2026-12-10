<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Get list of users (Admin only, with optional role/verified/search filter)
     */
    public function index(Request $request)
    {
        $query = User::query();

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->has('is_verified') && $request->is_verified !== '') {
            $query->where('is_verified', filter_var($request->is_verified, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $request->search);
            $query->where(function ($q) use ($escaped) {
                $q->where('nama', 'LIKE', "%{$escaped}%")
                  ->orWhere('username', 'LIKE', "%{$escaped}%")
                  ->orWhere('email', 'LIKE', "%{$escaped}%");
            });
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $users = $query->latest()->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $users
        ]);
    }

    /**
     * Get specific user by ID (Admin only)
     */
    public function show(User $user)
    {
        return response()->json([
            'status' => 'success',
            'data' => $user
        ]);
    }

    /**
     * Verify or unverify a user account (Admin only).
     */
    public function verify(Request $request, User $user, NotificationService $notificationService)
    {
        $request->validate([
            'is_verified' => 'sometimes|boolean',
        ]);

        $verified = $request->has('is_verified')
            ? $request->boolean('is_verified')
            : true;

        $user->update(['is_verified' => $verified]);

        $notificationService->send(
            $user,
            $verified ? 'Akun Terverifikasi' : 'Status Verifikasi Diperbarui',
            $verified
                ? 'Akun Anda telah diverifikasi oleh Admin Stuff2Help.'
                : 'Status verifikasi akun Anda telah dicabut oleh Admin.'
        );

        return response()->json([
            'status' => 'success',
            'message' => $verified ? 'User berhasil diverifikasi' : 'Verifikasi user dicabut',
            'data' => $user->fresh(),
        ]);
    }
}