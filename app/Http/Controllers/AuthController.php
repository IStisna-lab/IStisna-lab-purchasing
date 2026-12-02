<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmployeeApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // Tampilkan halaman login (redirect ke dashboard jika sudah login)
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('login');
    }

    // Fungsi untuk memproses login
    public function login(Request $request, EmployeeApiService $employeeApi)
    {
        $request->validate([
            'username' => 'required|string|max:255',
        ], [
            'username.required' => 'NIK wajib diisi.',
        ]);

        // 1. Ambil NIK (username) dari input form
        $nik = trim((string) $request->input('username'));

        $loginViaApi = false;

        // 2. Jika integrasi API karyawan aktif, verifikasi NIK via API lalu sync ke ar_employee.
        //    Catatan: kolom is_exit TIDAK dipakai sebagai gate login. Di data
        //    ar_employee, is_exit = 1 justru dipakai oleh akun-akun aktif
        //    (semua user ber-role), jadi memfilternya akan memblokir user valid.
        if ($employeeApi->isEnabled()) {
            $result = $employeeApi->authenticateByNik($nik);
            if ($result['ok'] && is_array($result['employee'])) {
                $employee = $employeeApi->syncEmployee($result['employee']);
                $loginViaApi = true;
            } elseif ($result['unreachable'] && config('employee_api.fallback_local', true)) {
                $employee = User::where('id_number', $nik)->first();
            } else {
                // Akun admin utama lokal tetap diizinkan login walau tidak terdaftar di API karyawan.
                $employee = User::where('id_number', $nik)
                    ->withRole('admin')
                    ->first();
            }
        } else {
            $employee = User::where('id_number', $nik)->first();
        }

        if ($employee) {
            // Jika ditemukan, login langsung (dukung opsi "Ingat Saya")
            Auth::login($employee, $request->boolean('remember'));
            $request->session()->regenerate();
            $request->session()->put('logged_in_at', now()->timezone('Asia/Jakarta')->toIso8601String());
            $request->session()->put('login_via_api', $loginViaApi);

            return redirect()->intended(route('dashboard'));
        }

        // 3. Jika salah, kembalikan ke halaman login dengan pesan error
        return redirect()
            ->route('login')
            ->withInput($request->only('username'))
            ->with('error', 'NIK yang Anda masukkan tidak terdaftar!');
    }

    // Fungsi untuk memproses logout
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
