<?php
/**
 * Déneige Go — Envoi de courriels (avec image de marque + conformité CASL).
 *
 * Par défaut : fonction mail() du serveur (aucune dépendance, aucune config).
 * Sur ton serveur DirectAdmin, avec SPF/DKIM configurés pour ton domaine,
 * la livraison est fiable.
 *
 * Pour passer à un envoi SMTP authentifié plus tard : installe PHPMailer et
 * remplace le corps de send_mail() — le reste de l'application n'y touche pas.
 */
declare(strict_types=1);

function send_mail(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
    $fromName = mb_encode_mimeheader(brand('company_name', MAIL_FROM_NAME), 'UTF-8');
    $subjEnc  = mb_encode_mimeheader($subject, 'UTF-8');

    $headers  = 'MIME-Version: 1.0' . "\r\n";
    $headers .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";
    $headers .= 'From: ' . $fromName . ' <' . MAIL_FROM . '>' . "\r\n";
    $headers .= 'Reply-To: ' . MAIL_REPLY_TO . "\r\n";
    $headers .= 'X-Mailer: Deneige Go' . "\r\n";

    $params = '-f' . MAIL_FROM; // enveloppe (améliore SPF)

    return @mail($toEmail, $subjEnc, $htmlBody, $headers, $params);
}

/** Raccourci pour un réglage de marque avec valeur par défaut. */
function brand(string $key, string $default = ''): string {
    $v = (string) setting($key, $default);
    return $v !== '' ? $v : $default;
}

/** En-tête de marque (logo ou nom) pour les courriels. */
function brand_header(string $bg): string {
    $name = e(brand('company_name', 'Déneige Go'));
    $logo = brand('logo_url', '');
    if ($logo !== '') {
        $logoImg = '<img src="' . e($logo) . '" alt="' . $name . '" style="max-height:46px;max-width:220px">';
        return '<div style="background:' . $bg . ';padding:18px 24px;border-radius:12px 12px 0 0;text-align:center">' . $logoImg . '</div>';
    }
    return '<div style="background:' . $bg . ';color:#fff;padding:20px 24px;border-radius:12px 12px 0 0">
      <div style="font-size:20px;font-weight:bold">' . $name . '</div></div>';
}

/** Pied de page conforme CASL : identification de l'expéditeur + désabonnement. */
function brand_footer(array $client): string {
    $name  = e(brand('company_name', 'Déneige Go'));
    $addr  = e(brand('company_address', ''));
    $phone = e(brand('company_phone', ''));
    $unsub = SITE_URL . '/track/unsubscribe.php?c=' . urlencode($client['token']);

    $ligneCoord = $name;
    if ($addr !== '')  $ligneCoord .= ' · ' . $addr;
    if ($phone !== '') $ligneCoord .= ' · ' . $phone;

    return '<p style="color:#7C8CA0;font-size:12px;text-align:center;margin-top:22px;line-height:1.6">'
        . $ligneCoord . '<br>'
        . 'Vous recevez ce message parce que vous êtes client du service de déneigement.<br>'
        . '<a href="' . e($unsub) . '" style="color:#7C8CA0">Se désabonner de ces avis</a>'
        . '</p>';
}

/** Gabarit HTML : le déneigeur approche. */
function mail_approach(array $client, int $etaMin, string $trackUrl): string {
    $name   = e($client['name']);
    $accent = brand('brand_color', '#134E86');
    $eta    = max(1, $etaMin);
    $header = brand_header($accent);
    $footer = brand_footer($client);
    return <<<HTML
<div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:auto;color:#15212F">
  $header
  <div style="border:1px solid #D3DFEC;border-top:0;border-radius:0 0 12px 12px;padding:24px">
    <div style="font-size:18px;font-weight:bold;margin-bottom:10px">🚜 Le déneigeur arrive bientôt</div>
    <p>Bonjour $name,</p>
    <p>Notre camion approche de votre secteur. Il devrait passer chez vous dans
       <strong>environ $eta minutes</strong>.</p>
    <p>Pensez à dégager les entrées si possible. Merci !</p>
    <p style="text-align:center;margin:28px 0 8px">
      <a href="$trackUrl" style="background:#DD6A24;color:#fff;text-decoration:none;
         padding:13px 26px;border-radius:10px;font-weight:bold;display:inline-block">
         Suivre le déneigeur sur la carte</a>
    </p>
    $footer
  </div>
</div>
HTML;
}

/** Gabarit HTML : secteur déneigé. */
function mail_done(array $client): string {
    $name   = e($client['name']);
    $header = brand_header('#2A8F60');
    $footer = brand_footer($client);
    return <<<HTML
<div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:auto;color:#15212F">
  $header
  <div style="border:1px solid #D3DFEC;border-top:0;border-radius:0 0 12px 12px;padding:24px">
    <div style="font-size:18px;font-weight:bold;margin-bottom:10px">✅ Votre secteur est déneigé</div>
    <p>Bonjour $name,</p>
    <p>Notre camion vient de passer dans votre secteur. Bonne journée !</p>
    $footer
  </div>
</div>
HTML;
}