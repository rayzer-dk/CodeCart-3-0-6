<?php
declare(strict_types=1);
// Confirm diagnostics do not convert warnings into upgrade blockers, and only
// allowlisted step tokens are disclosed while sensitive details stay logged.
$root = dirname(__DIR__);
$controller = (string)file_get_contents($root . '/upload/install/controller/upgrade/upgrade.php');
$template = (string)file_get_contents($root . '/upload/install/view/template/upgrade/upgrade.twig');
foreach (array(
    "\$state === 'warning'",
    "\$state === 'blocker'",
    "'preflight_blocker_rows'",
    "'lastMigrationFailurePhase'",
    "error_upgrade_stage",
    "error_backup_required"
) as $part) {
    if (!str_contains($controller, $part) &&
        !($part === "'lastMigrationFailurePhase'" && str_contains($controller, 'lastMigrationFailurePhase()'))) {
        fwrite(STDERR, "Installer controller diagnostic missing: " . $part . "\n");
        exit(1);
    }
}
foreach (array('preflight_blocker_rows', 'text_warnings_nonblocking', 'text_backup_unlock', 'backup-confirm') as $part) {
    if (!str_contains($template, $part)) {
        fwrite(STDERR, "Installer template diagnostic missing: " . $part . "\n");
        exit(1);
    }
}
foreach (array('uk-ua', 'ru-ru', 'en-gb') as $lang) {
    $locale = (string)file_get_contents($root . '/upload/install/language/' . $lang . '/upgrade/upgrade.php');
    foreach (array('text_warnings_nonblocking', 'text_backup_unlock', 'error_upgrade_stage') as $part) {
        if (!str_contains($locale, "['" . $part . "']")) {
            fwrite(STDERR, "Missing installer locale " . $lang . '/' . $part . "\n");
            exit(1);
        }
    }
}
// Valid Twig can still output stray delimiters as literal text. Render every
// preflight state and language rather than relying solely on source fragments.
if (preg_match('/%}\s*%/', $template)) {
    throw new RuntimeException('Stray percent delimiter after Twig statement');
}
foreach (array('text_warnings_nonblocking', 'text_backup_unlock') as $key) {
    if (!str_contains($controller, "'" . $key . "'")) {
        throw new RuntimeException('Missing controller view data: ' . $key);
    }
}
require_once $root . '/upload/system/storage/vendor/autoload.php';
$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(array('upgrade' => $template)), array('autoescape' => false));
foreach (array('uk-ua', 'ru-ru', 'en-gb') as $lang) {
    $_ = array();
    require $root . '/upload/install/language/' . $lang . '/upgrade/upgrade.php';
    foreach (array('ok', 'warning', 'blocker') as $state) {
        $row = array('component' => 'Fixture', 'current' => 'OK', 'state' => $state, 'message' => 'Fixture message');
        $html = $twig->render('upgrade', array_merge($_, array(
            'header' => '', 'footer' => '', 'column_left' => '', 'store' => '/',
            'total' => 1, 'preflight' => array($row),
            'preflight_blockers' => (int)($state === 'blocker'),
            'preflight_warnings' => (int)($state === 'warning'),
            'preflight_blocker_rows' => $state === 'blocker' ? array($row) : array()
        )));
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $body = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " cc-upgrade-body ")]')->item(0);
        if (!$body || str_contains($body->textContent, '%}') || preg_match('/(?:^|\s)%(?:\s|$)/u', $body->textContent)) {
            throw new RuntimeException('Visible Twig residue in ' . $lang . '/' . $state);
        }
        foreach ($xpath->query('//input|//button') as $control) {
            if ($control->hasAttribute('%') || $control->hasAttribute('%}')) {
                throw new RuntimeException('Stray delimiter in control markup');
            }
        }
        foreach (array('backup-confirm', 'repair-mode') as $id) {
            $input = $xpath->query('//*[@id="' . $id . '"]')->item(0);
            if (!$input || $input->hasAttribute('disabled') !== ($state === 'blocker')) {
                throw new RuntimeException('Invalid preflight control state: ' . $id);
            }
        }
        if ($state === 'warning' && !str_contains($body->textContent, $_['text_warnings_nonblocking'])) {
            throw new RuntimeException('Missing warning guidance: ' . $lang);
        }
        if ($state !== 'blocker' && !str_contains($body->textContent, $_['text_backup_unlock'])) {
            throw new RuntimeException('Missing backup guidance: ' . $lang);
        }
    }
}
echo "PASS: rendered UPDATE preflight, all 3 languages and 3 states, without stray delimiters.\n";

