<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MailjetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Administrateurs de la plateforme.
 * Seul le super administrateur (propriétaire) peut en ajouter, réinitialiser leur mot de passe ou les retirer ;
 * son propre compte n'est jamais modifiable ni supprimable.
 */
class PlatformAdminUsersController extends Controller
{
    public function index(Request $request)
    {
        $admins = User::where('role', 'platform_admin')->orderByDesc('is_platform_owner')->orderBy('name')->get();

        return view('platform.admins', [
            'admins' => $admins,
            'isOwner' => $request->user()->isPlatformOwner(),
        ]);
    }

    public function store(Request $request, MailjetService $mailer)
    {
        $this->ensureOwner($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users,email',
        ], ['email.unique' => 'Cette adresse est déjà utilisée par un autre compte.']);

        $password = Str::password(14, symbols: false);
        $admin = User::create([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'password' => $password,
            'role' => 'platform_admin',
            'organization_id' => null,
        ]);

        $sent = $this->sendCredentials($mailer, $admin, $password, 'Votre accès administrateur');

        return back()->with('success', 'Administrateur « ' . $admin->name . ' » créé.' . ($sent ? ' Ses accès lui ont été envoyés par email.' : ''))
            ->with('admin_password', ['name' => $admin->name, 'email' => $admin->email, 'password' => $password, 'sent' => $sent]);
    }

    public function resetPassword(Request $request, User $admin, MailjetService $mailer)
    {
        $this->ensureOwner($request);
        $this->ensureManageable($admin);

        $password = Str::password(14, symbols: false);
        $admin->forceFill(['password' => $password])->save();
        $sent = $this->sendCredentials($mailer, $admin, $password, 'Votre nouveau mot de passe administrateur');

        return back()->with('success', 'Nouveau mot de passe généré pour « ' . $admin->name . ' ».' . ($sent ? ' Il lui a été envoyé par email.' : ''))
            ->with('admin_password', ['name' => $admin->name, 'email' => $admin->email, 'password' => $password, 'sent' => $sent]);
    }

    public function destroy(Request $request, User $admin)
    {
        $this->ensureOwner($request);
        $this->ensureManageable($admin);
        $admin->delete();

        return back()->with('success', 'Administrateur « ' . $admin->name . ' » retiré.');
    }

    private function ensureOwner(Request $request): void
    {
        abort_unless($request->user()->isPlatformOwner(), 403, 'Seul le super administrateur peut gérer les administrateurs.');
    }

    /** Uniquement les autres administrateurs plateforme : jamais le super administrateur. */
    private function ensureManageable(User $admin): void
    {
        abort_unless($admin->isPlatformAdmin(), 404);
        abort_if($admin->isPlatformOwner(), 403, 'Le super administrateur ne peut être ni modifié ni supprimé.');
    }

    private function sendCredentials(MailjetService $mailer, User $admin, string $password, string $subject): bool
    {
        $url = route('platform.login');
        $text = "Bonjour {$admin->name},\n\nVoici vos accès à l’administration de la plateforme " . config('app.name') . " :\n\nConnexion : {$url}\nEmail : {$admin->email}\nMot de passe : {$password}\n\nConservez ce mot de passe en lieu sûr.";
        $html = '<div style="font-family:-apple-system,Helvetica,Arial,sans-serif;font-size:15px;color:#1d1d1f;line-height:1.5">'
            . '<p>Bonjour ' . e($admin->name) . ',</p><p>Voici vos accès à l’administration de la plateforme ' . e(config('app.name')) . ' :</p>'
            . '<p><a href="' . e($url) . '">' . e($url) . '</a><br>Email : <b>' . e($admin->email) . '</b><br>Mot de passe : <b>' . e($password) . '</b></p>'
            . '<p style="color:#6e6e73">Conservez ce mot de passe en lieu sûr.</p></div>';

        try {
            return (bool) ($mailer->sendSimpleEmail($admin->email, $admin->name, $subject . ' · ' . config('app.name'), $text, $html)['success'] ?? false);
        } catch (\Throwable $e) {
            Log::warning('Accès administrateur non envoyé', ['user_id' => $admin->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
