<?php

namespace App\Filters;

use App\Models\UserModel;
use App\Security\SessionIdentity;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Filters\FilterInterface;

/**
 * RoleFilter
 *
 * Memvalidasi apakah role user yang sedang login berhak mengakses route tertentu.
 * Gunakan sebagai argument di Routes.php atau via Config/Filters.php
 *
 * Contoh penggunaan di Routes:
 *   $routes->get('/users', 'UserManagement::index', ['filter' => 'role:admin']);
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        // Pastikan user sudah login
        if (! $session->get('logged_in')) {
            return redirect()->to(base_url('login'))
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        // Timeout sesi: logout otomatis setelah 20 menit tanpa aktivitas.
        // last_activity diperbarui di setiap request yang lolos filter ini,
        // jadi sesi hanya mati bila benar-benar tidak ada aktivitas.
        $lastActivity = (int) ($session->get('last_activity') ?? 0);
        if ($lastActivity > 0 && (time() - $lastActivity) > 1200) {
            // Cabut semua kunci otoritas dari sesi (tanpa destroy/regenerate,
            // agar pesan flash di redirect ini tersimpan normal), lalu
            // arahkan ke login dengan penjelasan.
            $session->remove([
                'logged_in', 'user_id', 'user_nama', 'user_role', 'user_email',
                'user_username', 'user_id_ruangan', 'auth_fingerprint', 'last_activity',
            ]);

            return redirect()->to(base_url('login'))
                ->with('error_title', 'Sesi Berakhir')
                ->with('error_desc', 'Sesi berakhir karena tidak ada aktivitas selama 20 menit. Silakan login kembali.');
        }
        $session->set('last_activity', time());

        // Otorisasi tidak boleh bergantung pada snapshot role/status saat login.
        // Perubahan password, role, ruangan, status aktif, atau penghapusan akun
        // mengubah fingerprint dan mencabut seluruh session lama pada request berikutnya.
        $user = (new UserModel())->find((int) $session->get('user_id'));
        if (! SessionIdentity::matches($session->get('auth_fingerprint'), $user)) {
            $session->destroy();

            return redirect()->to(base_url('login'))
                ->with('error', 'Sesi Anda sudah tidak berlaku. Silakan login kembali.');
        }

        // Sinkronkan field non-rahasia agar semua helper memakai state database saat ini.
        $session->set([
            'user_role'       => $user['role'],
            'user_id_ruangan' => $user['id_ruangan'] ?? null,
        ]);

        // Jika tidak ada argument role, berarti semua role diizinkan
        if (empty($arguments)) {
            return;
        }

        $role = $session->get('user_role');

        // Cek apakah role user ada di daftar yang diizinkan
        if (! in_array($role, $arguments, true)) {
            return redirect()->to(base_url('dashboard'))
                ->with('error', 'Akses ditolak. Anda tidak memiliki izin untuk halaman tersebut.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak diperlukan
    }
}
