<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SaasUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    // Les middlewares sont définis dans routes/web.php

    /**
     * Affiche la liste des utilisateurs
     */
    public function index()
    {
        $organizationId = auth()->user()->organization_id;
        $users = User::where('organization_id', $organizationId)
            ->where('role', '!=', 'scanner')
            ->orderBy('created_at', 'desc')
            ->get();
        // Agents d'accueil, gérés à part (pas d'accès à la console).
        $scanners = User::where('organization_id', $organizationId)->where('role', 'scanner')->withCount('scannerEvents')->orderBy('name')->get();
        $upcomingEvents = \App\Models\Event::where('organization_id', $organizationId)->whereDate('date_debut', '>=', now()->subDay()->toDateString())->orderBy('date_debut')->get(['id', 'titre', 'date_debut']);
        $smsCredits = \App\Support\SmsCredits::remaining(auth()->user()->organization);

        return view('users.index', compact('users', 'scanners', 'upcomingEvents', 'smsCredits'));
    }

    /**
     * Affiche le formulaire de création
     */
    public function create()
    {
        $quota = SaasUsage::forOrganization(auth()->user()->organization);

        return view('users.create', compact('quota'));
    }

    /**
     * Stocke un nouvel utilisateur
     */
    public function store(Request $request)
    {
        if (!SaasUsage::canAdd(auth()->user()->organization, 'users')) {
            return redirect()->route('users.index')
                ->with('error', SaasUsage::limitMessage(auth()->user()->organization, 'users'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role' => ['required', Rule::in(['admin', 'manager', 'moderateur'])],
        ]);

        User::create([
            'organization_id' => auth()->user()->organization_id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
        ]);

        return redirect()->route('users.index')
            ->with('success', 'Utilisateur créé avec succès.');
    }

    /**
     * Affiche le formulaire d'édition
     */
    public function edit(User $user)
    {
        return view('users.edit', compact('user'));
    }

    /**
     * Met à jour un utilisateur
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => 'nullable|string|min:8|confirmed',
            // Le rôle du super admin est figé : il n'est ni envoyé ni modifiable
            'role' => [Rule::requiredIf(!$user->isSuperAdmin()), Rule::in(['admin', 'manager', 'moderateur'])],
        ]);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        if (!$user->isSuperAdmin()) {
            $user->role = $validated['role'];
        }

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return redirect()->route('users.index')
            ->with('success', 'Utilisateur mis à jour avec succès.');
    }

    /**
     * Supprime un utilisateur
     */
    public function destroy(User $user)
    {
        // Empêcher la suppression du super admin
        if ($user->isSuperAdmin()) {
            return redirect()->route('users.index')
                ->with('error', 'Impossible de supprimer le super administrateur.');
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'Utilisateur supprimé avec succès.');
    }
}
