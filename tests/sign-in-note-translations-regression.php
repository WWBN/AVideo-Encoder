<?php
// php tests/sign-in-note-translations-regression.php
// view/index.php shows this note as plain text (jQuery .text()) after __(), which turns ASCII quotes
// into HTML entities. Every locale must name the button by its own label and stay readable there.
if (PHP_SAPI !== 'cli') { exit(1); }
$noteRoot = dirname(__DIR__) . '/';
$global = ['systemRootPath' => $noteRoot, 'webSiteRootURL' => 'http://localhost/'];
require_once $noteRoot . 'objects/functions.php';

function expectSignInNote($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$note = 'Check the Streamer Site, then click Sign in.';
$problems = [];
$checked = 0;
foreach (glob($noteRoot . 'locale/*.php') as $file) {
    $locale = basename($file, '.php');
    if (in_array($locale, ['function', 'index', 'locale.json'], true)) {
        continue;
    }
    $t = [];
    require $file;
    $checked++;
    if (empty($t['Signing in...']) || __('Signing in...') !== $t['Signing in...']) {
        $problems[] = "{$locale}: missing or unreadable sign-in status";
    }
    if (empty($t[$note])) {
        $problems[] = "{$locale}: missing";
        continue;
    }
    if (strpos($t[$note], $t['Sign in']) === false) {
        $problems[] = "{$locale}: does not name the button \"{$t['Sign in']}\"";
    }
    // The note points to a field on the same form, so it must use the name shown there.
    $siteName = $locale === 'ja_JP' ? $t['Streamer Site'] : 'Streamer';
    if (strpos($t[$note], $siteName) === false) {
        $problems[] = "{$locale}: does not name the site field \"{$siteName}\"";
    }
    if (__($note) !== $t[$note]) {
        $problems[] = "{$locale}: shown with HTML entities: " . __($note);
    }
    if ($locale === 'ko_KR' && strpos($t[$note], '을(를)') !== false) {
        $problems[] = 'ko_KR: choose a single object particle for the fixed button label';
    }
    // locale/si.php holds Slovenian text (Da, leto, teden), not Sinhala.
    if ($locale === 'si' && preg_match('/\p{Sinhala}/u', $t[$note])) {
        $problems[] = 'si: not in the language of the rest of the file';
    }
}
expectSignInNote($checked > 0, "{$checked} locale files loaded");
expectSignInNote($problems === [], 'every locale shows a readable sign-in note with its own button label'
    . ($problems ? "\n  " . implode("\n  ", $problems) : ''));
