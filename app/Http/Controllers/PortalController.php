<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    /**
     * Show the Sirkelta unified application portal.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $isSuperadmin = $user->hasRole('superadmin');

        $hasKeuanganAccess = $isSuperadmin || $user->hasAnyRole(['admin_keuangan', 'user_keuangan']);
        $hasWaSenderAccess = $isSuperadmin || $user->hasAnyRole(['admin_wasender', 'user_wasender']);

        $keuanganRoleLabel = 'Belum Ada Akses';
        if ($isSuperadmin) {
            $keuanganRoleLabel = 'Superadmin';
        } elseif ($user->hasRole('admin_keuangan')) {
            $keuanganRoleLabel = 'Admin Modul';
        } elseif ($user->hasRole('user_keuangan')) {
            $keuanganRoleLabel = 'Pengguna';
        }

        $waSenderRoleLabel = 'Belum Ada Akses';
        if ($isSuperadmin) {
            $waSenderRoleLabel = 'Superadmin';
        } elseif ($user->hasRole('admin_wasender')) {
            $waSenderRoleLabel = 'Admin Modul';
        } elseif ($user->hasRole('user_wasender')) {
            $waSenderRoleLabel = 'Pengguna';
        }

        $solutionRoleLabel = 'Terbuka Gratis';
        if ($isSuperadmin) {
            $solutionRoleLabel = 'Superadmin';
        } elseif ($user->hasRole('admin_solution')) {
            $solutionRoleLabel = 'Admin Solution';
        }

        $apps = [
            [
                'id' => 'keuangan',
                'name' => 'Sirkelta Keuangan',
                'description' => 'Pencatatan kas harian, multi-dompet digital, dan arus kas.',
                'route' => route('keuangan.dashboard'),
                'has_access' => $hasKeuanganAccess,
                'role_label' => $keuanganRoleLabel,
                'color' => 'emerald',
                'is_maintenance' => WebsiteSetting::get('app_maintenance_keuangan', '0') === '1',
                'maintenance_message' => WebsiteSetting::get('app_maintenance_keuangan_message', ''),
            ],
            [
                'id' => 'wasender',
                'name' => 'Sirkelta WaSender',
                'description' => 'Broadcast pesan WhatsApp, manajemen kontak, dan otomasi.',
                'route' => route('wasender.dashboard'),
                'has_access' => $hasWaSenderAccess,
                'role_label' => $waSenderRoleLabel,
                'color' => 'blue',
                'is_maintenance' => WebsiteSetting::get('app_maintenance_wasender', '0') === '1',
                'maintenance_message' => WebsiteSetting::get('app_maintenance_wasender_message', ''),
            ],
            [
                'id' => 'solution',
                'name' => 'Sirkelta Solution',
                'description' => 'Pesan jasa servis, shoes care, home cleaning, kurir, desain logo, hingga ebook & tutorial.',
                'route' => route('solution.catalog'),
                'has_access' => true,
                'role_label' => $solutionRoleLabel,
                'color' => 'amber',
                'is_maintenance' => WebsiteSetting::get('app_maintenance_solution', '0') === '1',
                'maintenance_message' => WebsiteSetting::get('app_maintenance_solution_message', ''),
            ],
        ];

        return Inertia::render('Portal/AppLauncher', [
            'apps' => $apps,
            'showOnboarding' => (bool) $request->has('onboarding'),
            'user' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
            ],
        ]);
    }
}
