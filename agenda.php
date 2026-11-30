<?php
/**
 * gitesvienne.fr : ajout d'un rendez-vous téléphonique dans l'agenda du téléphone.
 * Lien envoyé dans l'e-mail de notification (contact.php) : agenda.php?s=AAAA-MM-JJ HH:MM&k=clé
 * Renvoie un fichier .ics (format universel : agenda Samsung, iPhone, Outlook, Google...).
 * La clé empêche quiconque d'autre d'ouvrir les coordonnées des clients.
 */
date_default_timezone_set('Europe/Paris');
$SECRET = 'gv-agenda-4Tq8Lm2Zr7';

$slot = (string)($_GET['s'] ?? '');
$key  = (string)($_GET['k'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $slot) || !hash_equals(substr(hash_hmac('sha256', $slot, $SECRET), 0, 20), $key)) {
    http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo "Lien invalide."; exit;
}
$all = json_decode(@file_get_contents(__DIR__ . '/cache/rdv.json'), true) ?: [];
if (!isset($all[$slot])) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo "Rendez-vous introuvable (annulé ou trop ancien)."; exit; }
$r = $all[$slot];

$t = strtotime("$slot:00");
$esc = function ($s) { return str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], (string)$s); };
$fold = function ($line) { // lignes de 75 octets maximum (norme iCalendar)
    $out = ''; while (strlen($line) > 75) { $cut = 75; while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--; $out .= substr($line, 0, $cut) . "\r\n "; $line = substr($line, $cut); }
    return $out . $line;
};
$tel = $r['tel'] ?? '';
$desc = "Rendez-vous téléphonique pris sur gitesvienne.fr\nAppeler : " . ($r['nom'] ?? '') . " au $tel"
      . "\nE-mail : " . ($r['email'] ?? '')
      . (!empty($r['domaine']) ? "\nDomaine : " . $r['domaine'] : '')
      . (!empty($r['type']) ? "\nType : " . $r['type'] : '')
      . (!empty($r['message']) ? "\n\nMessage : " . $r['message'] : '');

$lines = [
  'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//gitesvienne.fr//rdv//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
  'BEGIN:VEVENT',
  'UID:rdv-' . md5($slot . ($r['email'] ?? '')) . '@gitesvienne.fr',
  'DTSTAMP:' . gmdate('Ymd\THis\Z'),
  'DTSTART:' . gmdate('Ymd\THis\Z', $t),
  'DTEND:' . gmdate('Ymd\THis\Z', $t + 15 * 60),
  'SUMMARY:' . $esc('Appel ' . ($r['nom'] ?? '') . " $tel"),
  'LOCATION:' . $esc($tel),
  'DESCRIPTION:' . $esc($desc),
  'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc('Appeler ' . ($r['nom'] ?? '') . " $tel"), 'TRIGGER:-PT10M', 'END:VALARM',
  'END:VEVENT', 'END:VCALENDAR',
];
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="rdv-' . date('Ymd-Hi', $t) . '.ics"');
header('Cache-Control: no-store');
echo implode("\r\n", array_map($fold, $lines)) . "\r\n";
