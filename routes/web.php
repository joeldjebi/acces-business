<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\EventOtpController;
use App\Http\Controllers\EventAccessController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\SaasSettingsController;
use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\PlatformLandingController;
use App\Http\Controllers\PlatformInvitationExperienceController;
use App\Http\Controllers\PlatformMailSettingsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\FineopayController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Routes publiques
Route::get('/media/events/{filename}', [MediaController::class, 'eventImage'])->where('filename', '[A-Za-z0-9._-]+')->name('media.events.image');
Route::get('/media/event-programmes/{filename}', [MediaController::class, 'eventProgramme'])->where('filename', '[A-Za-z0-9._-]+\.pdf')->name('media.events.programme');
Route::get('/media/organizations/{filename}', [MediaController::class, 'organizationLogo'])->where('filename', '[A-Za-z0-9._-]+')->name('media.organizations.logo');
Route::get('/media/music/{filename}', [MediaController::class, 'music'])->where('filename', '[A-Za-z0-9_-]+\.(mp3|m4a|aac|ogg|mp4)')->name('media.music');
Route::get('/media/videos/{filename}', [MediaController::class, 'video'])->where('filename', '[A-Za-z0-9_-]+\.(mp4|webm|mov)')->name('media.video');
Route::get('/media/landing/{filename}', [MediaController::class, 'landingImage'])->where('filename', '[A-Za-z0-9._-]+')->name('media.landing.image');

Route::get('/', function () {
    if (\Illuminate\Support\Facades\Schema::hasTable('users') && \App\Models\User::count() === 0) {
        return redirect('/register');
    }

    $landing = \App\Models\LandingPage::current();

    return view('landing', ['landing' => $landing, 'settings' => $landing->mergedSettings()]);
})->name('landing');

// Notification de paiement FineoPay (serveur à serveur, protégée par un jeton secret)
Route::post('/paiements/fineopay/callback/{token}', [FineopayController::class, 'callback'])->name('fineopay.callback')->middleware('throttle:60,1');

// Lien court des invitations envoyées par SMS
Route::get('/i/{code}', function (string $code) {
    $link = \App\Models\EventAccessLink::where('short_code', $code)->firstOrFail();

    return redirect()->to($link->access_url);
})->where('code', '[A-Za-z0-9]{6,12}')->name('invitation.short');

// Espace des agents d'accueil (rôle « scanner ») : connexion par téléphone, scan des invitations
Route::prefix('scan')->name('scan.')->group(function () {
    Route::get('/connexion', [\App\Http\Controllers\ScanController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [\App\Http\Controllers\ScanController::class, 'login'])->name('login.store')->middleware('throttle:6,1');
    Route::middleware(['auth', 'scanner'])->group(function () {
        Route::get('/', [\App\Http\Controllers\ScanController::class, 'index'])->name('index');
        Route::post('/deconnexion', [\App\Http\Controllers\ScanController::class, 'logout'])->name('logout');
        Route::get('/mot-de-passe', [\App\Http\Controllers\ScanController::class, 'showPassword'])->name('password');
        Route::put('/mot-de-passe', [\App\Http\Controllers\ScanController::class, 'updatePassword'])->name('password.update');
        Route::get('/evenements/{event}', [\App\Http\Controllers\ScanController::class, 'show'])->name('show');
        Route::post('/evenements/{event}/scan', [\App\Http\Controllers\ScanController::class, 'check'])->name('check')->middleware('throttle:240,1');
        Route::post('/evenements/{event}/sur-place', [\App\Http\Controllers\ScanController::class, 'onsite'])->name('onsite')->middleware('throttle:60,1');
    });
});

// Routes d'authentification
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'clientLogin'])->middleware('throttle:6,1');
Route::get('/platform/login', [AuthController::class, 'showPlatformLoginForm'])->name('platform.login');
Route::post('/platform/login', [AuthController::class, 'platformLogin'])->name('platform.login.store')->middleware('throttle:6,1');
Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:4,1');
Route::get('/client/login', [AuthController::class, 'showClientLoginForm'])->name('client.login');
Route::get('/client/login/{organization:slug}', [AuthController::class, 'showClientLoginForm'])->name('client.login.organization');
Route::post('/client/login', [AuthController::class, 'clientLogin'])->name('client.login.store')->middleware('throttle:6,1');
Route::get('/client/register', [AuthController::class, 'showRegisterForm'])->name('client.register.self');
Route::get('/client/register/{token}', [AuthController::class, 'showClientRegisterForm'])->name('client.register');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'role:platform_admin'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/dashboard', [PlatformAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/invitation-cards', [PlatformAdminController::class, 'invitationCards'])->name('invitation-cards');
    Route::get('/landing', [PlatformLandingController::class, 'edit'])->name('landing.edit');
    Route::put('/landing', [PlatformLandingController::class, 'update'])->name('landing.update');
    Route::get('/invitation-experience', [PlatformInvitationExperienceController::class, 'edit'])->name('invitation-experience.edit');
    Route::put('/invitation-experience', [PlatformInvitationExperienceController::class, 'update'])->name('invitation-experience.update');
    Route::get('/administrateurs', [\App\Http\Controllers\PlatformAdminUsersController::class, 'index'])->name('admins.index');
    Route::post('/administrateurs', [\App\Http\Controllers\PlatformAdminUsersController::class, 'store'])->name('admins.store');
    Route::post('/administrateurs/{admin}/mot-de-passe', [\App\Http\Controllers\PlatformAdminUsersController::class, 'resetPassword'])->name('admins.password');
    Route::delete('/administrateurs/{admin}', [\App\Http\Controllers\PlatformAdminUsersController::class, 'destroy'])->name('admins.destroy');
    Route::get('/emails', [PlatformMailSettingsController::class, 'edit'])->name('mail-settings.edit');
    Route::put('/emails/{channel}', [PlatformMailSettingsController::class, 'update'])->whereIn('channel', ['mail', 'sms'])->name('mail-settings.update');
    Route::post('/emails/{channel}/comptes', [PlatformMailSettingsController::class, 'storeAccount'])->whereIn('channel', ['mail', 'sms'])->name('mail-settings.accounts.store');
    Route::delete('/emails/{channel}/comptes/{account}', [PlatformMailSettingsController::class, 'destroyAccount'])->whereIn('channel', ['mail', 'sms'])->name('mail-settings.accounts.destroy');
    Route::post('/emails/{channel}/test', [PlatformMailSettingsController::class, 'test'])->whereIn('channel', ['mail', 'sms'])->name('mail-settings.test')->middleware('throttle:6,1');
    Route::get('/organizations', [PlatformAdminController::class, 'organizations'])->name('organizations');
    Route::post('/organizations', [PlatformAdminController::class, 'storeOrganization'])->name('organizations.store');
    Route::delete('/organizations/purge', [PlatformAdminController::class, 'purgeOrganizations'])->name('organizations.purge');
    Route::get('/organizations/{organization}/events/{event}', [PlatformAdminController::class, 'showOrganizationEvent'])->name('organizations.events.show');
    Route::get('/organizations/{organization}', [PlatformAdminController::class, 'showOrganization'])->name('organizations.show');
    Route::put('/organizations/{organization}', [PlatformAdminController::class, 'updateOrganization'])->name('organizations.update');
    Route::put('/organizations/{organization}/invitation-card', [PlatformAdminController::class, 'updateInvitationCardSettings'])->name('organizations.invitation-card.update');
    Route::post('/organizations/{organization}/onboarding-link', [PlatformAdminController::class, 'regenerateOnboardingLink'])->name('organizations.onboarding-link');
    Route::put('/organizations/{organization}/users/{user}/role', [PlatformAdminController::class, 'updateUserRole'])->name('organizations.users.role');
    Route::get('/plans', [PlatformAdminController::class, 'plans'])->name('plans');
    Route::post('/plans', [PlatformAdminController::class, 'storePlan'])->name('plans.store');
    Route::put('/plans/{plan}', [PlatformAdminController::class, 'updatePlan'])->name('plans.update');
    Route::get('/communication-packages', [PlatformAdminController::class, 'communicationPackages'])->name('communication-packages');
    Route::post('/communication-packages', [PlatformAdminController::class, 'storeCommunicationPackage'])->name('communication-packages.store');
    Route::put('/communication-packages/{package}', [PlatformAdminController::class, 'updateCommunicationPackage'])->name('communication-packages.update');
});


Route::middleware(['auth', 'role:platform_admin'])->prefix('platform')->group(function () {
    Route::get('/categories-evenement', [ReferenceDataController::class, 'categories'])->name('categories.index');
    Route::post('/categories-evenement', [ReferenceDataController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories-evenement/{category}', [ReferenceDataController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories-evenement/{category}', [ReferenceDataController::class, 'destroyCategory'])->name('categories.destroy');

    Route::get('/devises', [ReferenceDataController::class, 'devises'])->name('devises.index');
    Route::post('/devises', [ReferenceDataController::class, 'storeDevise'])->name('devises.store');
    Route::put('/devises/{devise}', [ReferenceDataController::class, 'updateDevise'])->name('devises.update');
    Route::delete('/devises/{devise}', [ReferenceDataController::class, 'destroyDevise'])->name('devises.destroy');

    Route::get('/localisations', [ReferenceDataController::class, 'localisations'])->name('localisations.index');
    Route::post('/pays', [ReferenceDataController::class, 'storeCountry'])->name('countries.store');
    Route::put('/pays/{country}', [ReferenceDataController::class, 'updateCountry'])->name('countries.update');
    Route::delete('/pays/{country}', [ReferenceDataController::class, 'destroyCountry'])->name('countries.destroy');
    Route::post('/villes', [ReferenceDataController::class, 'storeCity'])->name('cities.store');
    Route::put('/villes/{city}', [ReferenceDataController::class, 'updateCity'])->name('cities.update');
    Route::delete('/villes/{city}', [ReferenceDataController::class, 'destroyCity'])->name('cities.destroy');
});

// Routes protégées
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/mot-de-passe', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Gestion des utilisateurs (seulement pour super admin)
    Route::middleware('role:super_admin')->group(function () {
        Route::resource('users', UserController::class);

        Route::get('/saas/plans', [SaasSettingsController::class, 'plans'])->name('saas.plans');
        Route::post('/saas/plans', [SaasSettingsController::class, 'updatePlan'])->name('saas.plans.update');
        Route::get('/saas/facturation', [SaasSettingsController::class, 'billing'])->name('saas.billing');
        Route::get('/paiements/fineopay/retour/{invoice}', [FineopayController::class, 'return'])->name('fineopay.return');
        Route::put('/saas/facturation', [SaasSettingsController::class, 'updateBilling'])->name('saas.billing.update');
        Route::get('/saas/communications', [SaasSettingsController::class, 'communications'])->name('saas.communications');
        Route::put('/saas/communications/reminders', [SaasSettingsController::class, 'updateReminderSettings'])->name('saas.communications.reminders.update');
        Route::put('/saas/communications/sms-templates', [SaasSettingsController::class, 'updateSmsTemplate'])->name('saas.communications.sms-templates.update');
        Route::post('/saas/communications', [SaasSettingsController::class, 'purchaseCommunicationCredits'])->name('saas.communications.purchase');
        Route::get('/saas/branding', [SaasSettingsController::class, 'branding'])->name('saas.branding');
        Route::put('/saas/branding', [SaasSettingsController::class, 'updateBranding'])->name('saas.branding.update');
        Route::put('/saas/branding/experience', [SaasSettingsController::class, 'updateInvitationExperience'])->name('saas.branding.experience.update');
    });

    // Routes d'accès (admin) - Doit être avant la route resource pour éviter les conflits
    Route::middleware('role:super_admin,admin')->group(function () {
        Route::get('/events/download-csv-template', [EventAccessController::class, 'downloadCsvTemplate'])->name('events.download-csv-template');
    });

    // Gestion des événements (tous les utilisateurs authentifiés)
    Route::get('/events/geocode-location', [EventController::class, 'geocodeLocation'])
        ->middleware('throttle:30,1')
        ->name('events.geocode');
    Route::post('/events/draft', [EventController::class, 'saveDraft'])->name('events.draft');
    Route::delete('/events/destroy-all', [EventController::class, 'destroyAll'])->name('events.destroy-all');
    Route::resource('events', EventController::class);

    // Routes pour les inscriptions et accès aux événements
    Route::post('/events/{event}/register', [EventRegistrationController::class, 'store'])->name('events.register');

    // Routes d'accès (admin)
    Route::middleware('role:super_admin,admin')->group(function () {
        Route::get('/events/{event}/send-link', [EventAccessController::class, 'showSendLinkForm'])->name('events.send-link');
        Route::post('/events/{event}/send-link', [EventAccessController::class, 'sendLink'])->name('events.send-link.store');
        Route::post('/events/{event}/send-link/sms', [EventAccessController::class, 'sendSms'])->name('events.send-link.sms');
        // Agents d'accueil (scanners)
        Route::get('/events/{event}/accueil', [\App\Http\Controllers\ScannerManagementController::class, 'eventTeam'])->name('events.scanners');
        Route::post('/events/{event}/accueil', [\App\Http\Controllers\ScannerManagementController::class, 'attach'])->name('events.scanners.attach');
        Route::delete('/events/{event}/accueil/{scanner}', [\App\Http\Controllers\ScannerManagementController::class, 'detach'])->name('events.scanners.detach');
        Route::put('/events/{event}/accueil/sur-place', [\App\Http\Controllers\ScannerManagementController::class, 'toggleOnsite'])->name('events.scanners.onsite');
        Route::post('/scanners', [\App\Http\Controllers\ScannerManagementController::class, 'store'])->name('scanners.store');
        Route::post('/scanners/{scanner}/acces', [\App\Http\Controllers\ScannerManagementController::class, 'resend'])->name('scanners.resend');
        Route::delete('/scanners/{scanner}', [\App\Http\Controllers\ScannerManagementController::class, 'destroy'])->name('scanners.destroy');
        Route::delete('/events/{event}/send-link/{accessLink}', [EventAccessController::class, 'destroyLink'])->name('events.send-link.destroy');
        Route::get('/events/{event}/registrations', [EventRegistrationController::class, 'index'])->name('events.registrations');
        Route::post('/events/{event}/registrations/communications', [EventRegistrationController::class, 'sendBulkCommunication'])->name('events.registrations.communications.send');
        Route::get('/events/{event}/registrations/{registration}/detail', [EventRegistrationController::class, 'registrationDetail'])->name('events.registrations.show');
        Route::get('/events/{event}/confirmed-attendees', [EventRegistrationController::class, 'confirmedAttendees'])->name('events.confirmed-attendees');
        Route::get('/events/{event}/confirmed-attendees/{registration}', [EventRegistrationController::class, 'confirmedAttendeeDetail'])->name('events.confirmed-attendees.show');
        Route::get('/events/{event}/check-in', [EventRegistrationController::class, 'checkInDashboard'])->name('events.check-in');
        Route::post('/events/{event}/check-in/token', [EventRegistrationController::class, 'checkInByToken'])->name('events.check-in.token');
        Route::post('/events/{event}/registrations/{registration}/check-in', [EventRegistrationController::class, 'checkIn'])->name('events.registrations.check-in');
        Route::post('/events/{event}/reminders/send', [EventRegistrationController::class, 'sendReminders'])->name('events.reminders.send');
        Route::post('/events/{event}/thank-you-sms/send', [EventRegistrationController::class, 'sendThankYouSms'])->name('events.thank-you-sms.send');
        Route::post('/events/{event}/registrations/{registration}/representative/resend', [EventRegistrationController::class, 'resendRepresentativeConfirmation'])->name('events.registrations.representative.resend');
    });
});

// Routes publiques pour l'accès avec token (privé/invitation)
Route::get('/events/{event}/access/{token}', [EventAccessController::class, 'showAccessForm'])->name('events.access');

// Routes OTP publiques (pour l'accès sans authentification)
Route::post('/events/{event}/request-otp', [EventOtpController::class, 'requestOtp'])->name('events.request-otp');
Route::post('/events/{event}/verify-otp', [EventOtpController::class, 'verifyOtp'])->name('events.verify-otp');

// Routes publiques pour répondre après vérification OTP
Route::get('/events/{event}/respond', [EventRegistrationController::class, 'showResponseForm'])->name('events.respond');
Route::post('/events/{event}/respond', [EventRegistrationController::class, 'submitResponse'])->name('events.submit-response');
Route::get('/events/{event}/response-confirmation', [EventRegistrationController::class, 'showResponseConfirmation'])->name('events.response-confirmation');
Route::get('/events/{event}/billet/retour/{reference}', [EventRegistrationController::class, 'ticketPaymentReturn'])->where('reference', 'TKT-[A-Za-z0-9-]+')->name('events.ticket.return');
Route::get('/representations/{token}/confirm', [EventRegistrationController::class, 'showRepresentativeConfirmation'])->name('representations.confirm');
Route::post('/representations/{token}/confirm', [EventRegistrationController::class, 'confirmRepresentative'])->name('representations.confirm.store');

// Route publique pour télécharger la carte d'invitation PDF (sécurisée par token unique)
Route::get('/invitation/download/{token}', [EventRegistrationController::class, 'downloadInvitationCard'])->name('invitation.download');
Route::get('/event-communications/files/{token}', [EventRegistrationController::class, 'downloadCommunicationAttachment'])->name('event-communications.attachment');
Route::get('/wallet/apple/{token}.pkpass', [EventRegistrationController::class, 'downloadAppleWalletPass'])->name('wallet.apple');

// Route pour vérifier le QR code (publique)
Route::get('/events/verify-qr/{token}', [EventRegistrationController::class, 'verifyQr'])->name('events.verify-qr');
Route::post('/events/verify-qr/{token}/check-in', [EventRegistrationController::class, 'checkInFromQr'])->middleware(['auth', 'tenant', 'role:super_admin,admin'])->name('events.verify-qr.check-in');
