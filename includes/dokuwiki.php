<?php
/**
 * @date_cre: Sun 2026-11-01
 * @date_mut: Thu 2026-12-03
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Builds contextual documentation links and accessible information icons.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:dokuwiki
 */

declare(strict_types=1);

require_once __DIR__ . '/module_guard.php';
require_once __DIR__ . '/credentials_config.php';

/**
 * Build a stable wiki URL; an empty configuration disables documentation links.
 *
 * @param string $level The level.
 * @param string $pageId The page id.
 * @param ?string $language Language code.
 *
 * @return string The resulting text.
 */
function fn_dokuwikiUrl(string $level, string $pageId, ?string $language = null): string
{
    if (!in_array($level, ['users', 'dev', 'testers', 'extern'], true)
        || preg_match('/^[0-9]+$/D', $pageId) !== 1) {
        throw new InvalidArgumentException('Invalid documentation level or page ID.');
    }

    $settings = grompil_deployment_settings(GROMPIL_ROOT);
    $baseUrl = trim((string) ($settings['dokuwiki'] ?? ''));
    if ($baseUrl === '') {
        return '';
    }
    $parts = parse_url($baseUrl);
    if ($parts === false || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
        || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])
        || isset($parts['user']) || isset($parts['pass'])) {
        throw new InvalidArgumentException('Invalid DokuWiki base URL.');
    }

    $language = strtolower($language ?? (string) ($_SESSION['language'] ?? 'nl'));
    if (!in_array($language, ['nl', 'fr', 'en', 'de'], true)) {
        $language = 'nl';
    }
    $languagePrefix = $language . ':';

    return rtrim($baseUrl, '/') . '/doku.php?id=' . $languagePrefix . 'doc:grompil:' . $level . ':' . $pageId;
}

/**
 * Render the shared document-style information icon as inline SVG.
 *
 * @return string The resulting SVG markup.
 */
function fn_infoDocumentSvg(): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none"'
        . ' stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"'
        . ' viewBox="0 0 16 16" aria-hidden="true" focusable="false">'
        . '<path d="M3 2.75h8.5a1.75 1.75 0 0 1 1.75 1.75v9H4.25A2.25 2.25 0 0 1 2 11.25V3.75A1 1 0 0 1 3 2.75Z"/>'
        . '<path d="M2 11.25A2.25 2.25 0 0 1 4.25 9H13.25M5 5.5h5.5M5 7.25h4"/>'
        . '</svg>';
}

/**
 * Render a keyboard-accessible information link with a localized accessible name.
 *
 * @param string $level The level.
 * @param string $pageId The page id.
 *
 * @return string The resulting text.
 */
function fn_dokuwikiIcon(string $level, string $pageId): string
{
    $url = fn_dokuwikiUrl($level, $pageId);
    if ($url === '') {
        return '';
    }
    $labels = [
        'NL' => 'Meer informatie (opent in een nieuw tabblad)',
        'FR' => 'Plus d’informations (s’ouvre dans un nouvel onglet)',
        'EN' => 'More information (opens in a new tab)',
        'DE' => 'Weitere Informationen (öffnet in einem neuen Tab)',
    ];
    $label = $labels[strtoupper((string) ($_SESSION['language'] ?? 'NL'))] ?? $labels['EN'];
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return '<a class="dokuwiki-help btn btn-sm btn-outline-primary p-1 d-inline-flex align-middle ms-2" href="' . $escape($url)
        . '" target="_blank" rel="noopener noreferrer" aria-label="' . $escape($label)
        . '" title="' . $escape($label) . '">'
        . fn_infoDocumentSvg() . '</a>';
}
