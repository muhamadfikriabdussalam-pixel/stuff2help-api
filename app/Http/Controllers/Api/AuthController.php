<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Extract a public-disk relative path from a stored URL or path.
     */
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
     * Resolve an explicit CA bundle path on Windows if PHP ini omits curl.cainfo/openssl.cafile.
     */
    private function resolveCaBundleOption(): array
    {
        $configured = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        if ($configured && is_file($configured)) {
            return [];
        }

        $candidates = [
            'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\mingw64\\ssl\\certs\\ca-bundle.crt',
            'C:\\tools\\php85\\extras\\ssl\\cacert.pem',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return ['verify' => $path];
            }
        }

        return [];
    }

    /**
     * Verify a Supabase OAuth access token or Google ID token and return verified identity claims.
     *
     * @return array{email: string, sub: string, nama: ?string, foto_profil: ?string}|null
     */
    private function verifyOAuthToken(Request $request): ?array
    {
        $httpOptions = $this->resolveCaBundleOption();

        if ($request->filled('access_token')) {
            $supabaseUrl = rtrim((string) config('services.supabase.url'), '/');
            $anonKey = (string) config('services.supabase.anon_key');
            if ($supabaseUrl === '' || $anonKey === '') {
                abort(500, 'Supabase authentication is not configured on the server.');
            }

            $response = Http::timeout(10)
                ->withOptions($httpOptions)
                ->withToken($request->access_token)
                ->withHeaders(['apikey' => $anonKey])
                ->get($supabaseUrl . '/auth/v1/user');

            if (!$response->successful()) {
                return null;
            }

            $payload = $response->json();
            $email = $payload['email'] ?? null;
            $sub = $payload['id'] ?? null;
            $meta = $payload['user_metadata'] ?? [];

            if (!$email || !$sub) {
                return null;
            }

            return [
                'email' => (string) $email,
                'sub' => (string) $sub,
                'nama' => $meta['full_name'] ?? $meta['name'] ?? null,
                'foto_profil' => $meta['avatar_url'] ?? $meta['picture'] ?? null,
            ];
        }

        if ($request->filled('id_token')) {
            $response = Http::timeout(10)
                ->withOptions($httpOptions)
                ->get('https://oauth2.googleapis.com/tokeninfo', [
                    'id_token' => $request->id_token,
                ]);

            if (!$response->successful()) {
                return null;
            }

            $payload = $response->json();
            $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $email = $payload['email'] ?? null;
            $sub = $payload['sub'] ?? null;

            if (!$emailVerified || !$email || !$sub) {
                return null;
            }

            $allowedClientIds = array_filter(array_map(
                'trim',
                explode(',', (string) config('services.google.client_id'))
            ));
            if (!empty($allowedClientIds) && !in_array($payload['aud'] ?? '', $allowedClientIds, true)) {
                return null;
            }

            return [
                'email' => (string) $email,
                'sub' => (string) $sub,
                'nama' => $payload['name'] ?? null,
                'foto_profil' => $payload['picture'] ?? null,
            ];
        }

        return null;
    }

    /**
     * Generate a unique username <= 50 characters derived from email.
     */
    private function generateUniqueUsername(string $email): string
    {
        $base = Str::slug(explode('@', $email)[0], '_');
        $base = $base !== '' ? Str::limit($base, 40, '') : 'user';

        do {
            $candidate = $base . '_' . Str::lower(Str::random(5));
        } while (User::where('username', $candidate)->exists());

        return $candidate;
    }

    /**
     * Format user payload consistently for auth responses.
     */
    private function formatAuthUser(User $user): array
    {
        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role,
            'no_hp' => $user->no_hp,
            'alamat' => $user->alamat,
            'kota' => $user->kota,
            'foto_profil' => $user->foto_profil,
            'is_verified' => $user->is_verified,
            'poin' => $user->poin,
            'rating' => $user->rating,
        ];
    }

    /**
     * Register user baru
     */
    public function register(RegisterRequest $request)
    {
        $user = User::create([
            'nama' => $request->nama,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'no_hp' => $request->no_hp,
            'alamat' => $request->alamat,
            'kota' => $request->kota,
            'is_verified' => $request->role === 'Donatur',
            'poin' => 0,
            'rating' => 0.00,
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Registrasi berhasil',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatAuthUser($user),
        ], 201);
    }

    /**
     * Login user
     */
    public function login(LoginRequest $request)
    {
        $user = User::where('email', $request->username_or_email)
            ->orWhere('username', $request->username_or_email)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Username/Email atau Password salah'
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatAuthUser($user),
        ]);
    }

    /**
     * Logout user (hapus token saat ini)
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logout berhasil'
        ]);
    }

    /**
     * Ambil data profile user yang sedang login
     */
    public function profile(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'data' => $request->user()
        ]);
    }

    /**
     * Update profile (termasuk upload foto profil)
     */
    public function updateProfile(UpdateProfileRequest $request)
    {
        $user = $request->user();

        $data = $request->only(['nama', 'username', 'email', 'no_hp', 'alamat', 'kota']);

        if ($request->hasFile('foto_profil')) {
            $oldPath = $this->extractPublicStoragePath($user->foto_profil);
            if ($oldPath && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }

            $file = $request->file('foto_profil');
            $filename = Str::random(40) . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('profil', $filename, 'public');
            $data['foto_profil'] = Storage::url($path);
        }

        $user->update($data);
        $user->refresh();

        return response()->json([
            'status' => 'success',
            'message' => 'Profil berhasil diperbarui',
            'data' => $user
        ]);
    }

    /**
     * Sinkronisasi akun Google / Supabase OAuth secara aman.
     */
    public function syncGoogleUser(Request $request)
    {
        $request->validate([
            'access_token' => 'required_without:id_token|string',
            'id_token' => 'required_without:access_token|string',
            'role' => 'nullable|in:Donatur,Penerima,Driver',
            'nama' => 'nullable|string|max:100',
            'foto_profil' => 'nullable|string|max:2048',
        ]);

        $verified = $this->verifyOAuthToken($request);
        if (!$verified) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token autentikasi Google/Supabase tidak valid',
            ], 401);
        }

        $user = User::where('google_id', $verified['sub'])
            ->orWhere('email', $verified['email'])
            ->first();

        $isNewUser = false;

        if (!$user) {
            $isNewUser = true;
            $role = $request->input('role', 'Donatur');
            $nama = Str::limit((string) ($verified['nama'] ?? $request->input('nama') ?? explode('@', $verified['email'])[0]), 100, '');

            $user = User::create([
                'nama' => $nama,
                'username' => $this->generateUniqueUsername($verified['email']),
                'email' => $verified['email'],
                'google_id' => $verified['sub'],
                'role' => $role,
                'is_verified' => $role === 'Donatur',
                'foto_profil' => $verified['foto_profil'] ?? $request->input('foto_profil'),
                'password' => Hash::make(Str::random(32)),
                'poin' => 0,
                'rating' => 0.00,
            ]);
        } else {
            $updates = [
                'google_id' => $verified['sub'],
            ];

            if (!$user->foto_profil && ($verified['foto_profil'] ?? $request->input('foto_profil'))) {
                $updates['foto_profil'] = $verified['foto_profil'] ?? $request->input('foto_profil');
            }

            // Izinkan set role saat onboarding awal jika belum memiliki aktivitas dan bukan Admin
            if (
                $request->filled('role') &&
                $user->role !== 'Admin' &&
                $user->role !== $request->role &&
                !$user->barangDonasi()->exists() &&
                !$user->permintaanBarang()->exists() &&
                !$user->distribusiDriver()->exists()
            ) {
                $updates['role'] = $request->role;
                $updates['is_verified'] = $request->role === 'Donatur';
            }

            $user->update($updates);
            $user->refresh();
        }

        $token = $user->createToken('google-auth')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'User synced successfully',
            'is_new_user' => $isNewUser,
            'user' => $this->formatAuthUser($user),
            'token' => $token,
            'access_token' => $token,
        ]);
    }
}