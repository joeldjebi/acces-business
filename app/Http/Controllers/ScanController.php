<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\CheckInService;
use App\Services\OnsiteRegistrationService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Espace des agents d'accueil (rôle « scanner ») : connexion par téléphone, scan des invitations
 * sur les seuls événements qui leur sont attribués.
 */
class ScanController extends Controller
{
    public function showLogin()
    {
        if (Auth::check() && Auth::user()->isScanner()) {
            return redirect()->route('scan.index');
        }

        return view('scan.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['phone' => 'required|string|max:30', 'password' => 'required|string']);
        $phone = SmsService::normalizePhone($data['phone']);
        $user = $phone ? User::where('phone', $phone)->where('role', 'scanner')->first() : null;

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['phone' => 'Numéro ou mot de passe incorrect.']);
        }

        $organization = $user->organization;
        if (!$organization || !in_array($organization->status, ['active', 'trialing'], true)) {
            throw ValidationException::withMessages(['phone' => 'L’espace de cette structure est suspendu.']);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route($user->must_change_password ? 'scan.password' : 'scan.index');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('scan.login');
    }

    public function showPassword()
    {
        return view('scan.password');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]]);
        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();

        return redirect()->route('scan.index')->with('success', 'Mot de passe enregistré.');
    }

    /** Événements autorisés, du jour et à venir (et ceux de la veille, pour les soirées qui finissent tard). */
    public function index(Request $request)
    {
        $events = $request->user()->scannerEvents()
            ->where('statut', '!=', 'annule')
            ->whereDate('date_debut', '>=', now()->subDay()->toDateString())
            ->orderBy('date_debut')->orderBy('heure_debut')
            ->get()
            ->map(fn (Event $event) => ['event' => $event, 'stats' => CheckInService::stats($event)]);

        return view('scan.index', compact('events'));
    }

    public function show(Request $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        return view('scan.show', ['event' => $event, 'stats' => CheckInService::stats($event)]);
    }

    /** Valide un QR code (automatiquement dès le scan) et renvoie le résultat à afficher. */
    public function check(Request $request, Event $event, CheckInService $checkIn)
    {
        $this->authorizeEvent($request, $event);
        $data = $request->validate(['code' => 'required|string|max:500']);

        return response()->json($checkIn->check($event, $data['code'], $request) + ['stats' => CheckInService::stats($event)]);
    }

    /** Ajoute un invité sur place (si la structure l'a autorisé) et valide son entrée. */
    public function onsite(Request $request, Event $event, OnsiteRegistrationService $onsite)
    {
        $this->authorizeEvent($request, $event);
        $data = $request->validate([
            'prenom' => 'nullable|string|max:100',
            'nom' => 'required|string|max:100',
            'telephone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'entreprise' => 'nullable|string|max:150',
            'payment' => ['nullable', Rule::in(array_keys(OnsiteRegistrationService::PAYMENT_MODES))],
            'notify_email' => 'nullable|boolean',
            'notify_sms' => 'nullable|boolean',
        ], ['nom.required' => 'Indiquez au moins le nom de l’invité.']);

        return response()->json($onsite->register($event, $data, $request->user(), $request) + ['stats' => CheckInService::stats($event)]);
    }

    private function authorizeEvent(Request $request, Event $event): void
    {
        abort_unless($request->user()->scannerEvents()->whereKey($event->id)->exists(), 403, 'Vous n’êtes pas autorisé à scanner pour cet événement.');
    }
}
