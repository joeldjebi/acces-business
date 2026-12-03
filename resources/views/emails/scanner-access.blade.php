<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Vos accès scanner</title></head>
<body style="margin:0; padding:0; background:#ffffff; font-family:-apple-system, BlinkMacSystemFont, 'SF Pro Text', 'Helvetica Neue', Helvetica, Arial, sans-serif; color:#1d1d1f;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#ffffff; padding:34px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px; border:1px solid #e5e5ea; border-radius:18px;">
                    <tr>
                        <td style="padding:30px 30px 10px;">
                            <p style="margin:0 0 6px; color:#6e6e73; font-size:13px;">{{ $brand }}</p>
                            <h1 style="margin:0 0 14px; font-size:24px; line-height:1.25;">Vos accès pour scanner les invitations</h1>
                            <p style="margin:0 0 18px; color:#3a3a3c; font-size:15px; line-height:1.6;">Bonjour {{ $user->name }}, vous êtes chargé(e) de l’accueil pour <strong>{{ $eventTitle }}</strong>. Connectez-vous depuis votre téléphone pour scanner les invitations à l’entrée.</p>
                            <div style="background:#f5f5f7; border-radius:14px; padding:16px 18px; font-size:15px; line-height:1.8;">
                                Téléphone : <strong>{{ $phone }}</strong><br>
                                Mot de passe provisoire : <strong style="font-family:'SF Mono', Menlo, monospace; letter-spacing:1px;">{{ $password }}</strong>
                            </div>
                            <p style="margin:22px 0 6px;"><a href="{{ $loginUrl }}" style="display:inline-block; background:#0071e3; color:#ffffff; text-decoration:none; padding:13px 24px; border-radius:999px; font-weight:600;">Se connecter</a></p>
                            <p style="margin:16px 0 24px; color:#6e6e73; font-size:13px; line-height:1.6;">Vous choisirez votre propre mot de passe à la première connexion. Ne partagez pas ces informations.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
