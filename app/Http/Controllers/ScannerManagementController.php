<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\ScannerAccessService;
use App\Support\SmsCredits;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gestion des agents d'accueil par la structure : depuis « Utilisateurs » ou l'onglet « Accueil » d'un événement.
 */
class ScannerManagementController extends Controller
{
    /** Onglet « Accueil » d'un événement : scanners autorisés. */
    public function eventTeam(Event $event)
    {
        $organization = auth()->user()->organization;

        return view('events.scanners', [
            'event' => $event,
            'scanners' => $event->scanners()->orderBy('name')->get(),
            'available' => User::where('organization_id', $organization->id)->where('role', 'scanner')
                ->whereDoesntHave('scannerEvents', fn ($q) => $q->whereKey($event->id))->orderBy('name')->get(),
            'smsCredits' => SmsCredits::remaining($organization),
            'onsiteCount' => \App\Models\EventRegistration::where('event_id', $event->id)->where('source', 'sur_place')->count(),
        ]);
    }

    /** Crée un scanner (ou complète celui qui a ce numéro), l'autorise sur les événements choisis et lui envoie ses accès. */
    public function store(Request $request, ScannerAccessService $scanners)
    {
        $organization = auth()->user()->organization;
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:30',
            'email' => ['nullable', 'email', 'max:255', Rule::requiredIf(fn () => in_array($request->input('channel'), ['email', 'both'], true))],
            'channel' => ['required', Rule::in(['email', 'sms', 'both'])],
            'event_ids' => 'nullable|array',
            'event_ids.*' => 'integer',
        ], ['email.required' => 'Indiquez un email pour envoyer les accès par email.']);

        $result = $scanners->upsert($organization, $data, $data['event_ids'] ?? []);
        $event = !empty($data['event_ids']) && count($data['event_ids']) === 1 ? Event::where('organization_id', $organization->id)->find($data['event_ids'][0]) : null;
        $sent = $scanners->sendCredentials($result['user'], $data['channel'], $event);

        return back()->with('success', ($result['created'] ? 'Scanner créé' : 'Scanner mis à jour') . ' : ' . ScannerAccessService::summary($sent) . '.');
    }

    /** Autorise un scanner existant sur un événement. */
    public function attach(Request $request, Event $event)
    {
        $data = $request->validate(['user_id' => 'required|integer']);
        $scanner = User::where('organization_id', $event->organization_id)->where('role', 'scanner')->findOrFail($data['user_id']);
        $scanner->scannerEvents()->syncWithoutDetaching([$event->id]);

        return back()->with('success', $scanner->name . ' peut maintenant scanner cet événement.');
    }

    /** Autorise (ou non) les agents d'accueil à ajouter des invités sur place. */
    public function toggleOnsite(Request $request, Event $event)
    {
        $enabled = $request->boolean('allow_onsite_registration');
        $event->forceFill(['allow_onsite_registration' => $enabled])->save();

        return back()->with('success', $enabled
            ? 'Les agents d’accueil peuvent ajouter des invités sur place.'
            : 'Ajout d’invités sur place désactivé.');
    }

    /** Retire l'autorisation d'un scanner sur un événement. */
    public function detach(Event $event, User $scanner)
    {
        abort_unless($scanner->isScanner() && (int) $scanner->organization_id === (int) $event->organization_id, 404);
        $scanner->scannerEvents()->detach($event->id);

        return back()->with('success', $scanner->name . ' ne peut plus scanner cet événement.');
    }

    /** Génère un nouveau mot de passe provisoire et le renvoie. */
    public function resend(Request $request, User $scanner, ScannerAccessService $scanners)
    {
        abort_unless($scanner->isScanner() && (int) $scanner->organization_id === (int) auth()->user()->organization_id, 404);
        $data = $request->validate(['channel' => ['required', Rule::in(['email', 'sms', 'both'])]]);

        return back()->with('success', 'Nouveaux accès pour ' . $scanner->name . ' : ' . ScannerAccessService::summary($scanners->sendCredentials($scanner, $data['channel'])) . '.');
    }

    /** Supprime le compte scanner. */
    public function destroy(User $scanner)
    {
        abort_unless($scanner->isScanner() && (int) $scanner->organization_id === (int) auth()->user()->organization_id, 404);
        $scanner->delete();

        return back()->with('success', 'Scanner supprimé.');
    }
}
