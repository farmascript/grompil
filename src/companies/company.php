<?php
/**
 * @date_cre: Sun 2026-10-18 20:35:48
 * @date_mut: Thu 2026-11-26
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Routes and displays the public company website.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:src:companies:company
 */

declare(strict_types=1);

require_once GROMPIL_ROOT . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['c'] ?? ''));
$company = resolve_company_slug($slug);
if ($company === null) {
    // A private company still has a valid entry point for its staff.
    // Keep its public pages hidden and send visitors to the company login.
    $privateCompany = resolve_company_slug($slug, false);
    if ($privateCompany !== null) {
        header('Location: login.php?c=' . rawurlencode($slug), true, 302);
        exit;
    }
    grompil_show_error(404, 12544, 'Deze website is niet beschikbaar. Controleer de link of neem contact op met het bedrijf.', 'Website niet beschikbaar');
}
set_database_tenant_context((int) $company['id'], (string) ($_SESSION['user_code'] ?? ''), false);
$page = (string) ($_GET['page'] ?? 'home');
$validPages = ['home', 'services', 'about_us', 'contact'];
if (!in_array($page, $validPages, true)) {
    $page = 'home';
}
$language = strtoupper((string) ($_SESSION['language'] ?? $company['default_language'] ?? 'NL'));
$language = in_array($language, ['NL', 'FR', 'EN', 'DE'], true) ? $language : 'NL';
$defaults = [
    'NL' => [
        'home' => ['Welkom bij @company@', 'Welkom op de website van @company@. Hier vind je informatie over onze diensten en contactgegevens.'],
        'services' => ['Onze diensten', 'We helpen je graag verder met onze diensten en persoonlijke ondersteuning.'],
        'about_us' => ['Over ons', 'We staan klaar voor zorg die dichtbij en begrijpelijk blijft. We luisteren, denken mee en helpen je met kennis van zaken.'],
        'contact' => ['Contact', 'Neem contact met ons op via de gegevens die je van ons hebt ontvangen.'],
    ],
    'FR' => [
        'home' => ['Bienvenue chez @company@', 'Bienvenue sur le site de @company@. Vous trouverez ici des informations sur nos services et nos coordonnées.'],
        'services' => ['Nos services', 'Nous vous accompagnons avec nos services et un soutien personnalisé.'],
        'about_us' => ['À propos', 'Nous sommes là pour des soins proches et faciles à comprendre. Nous vous écoutons, réfléchissons avec vous et vous aidons avec notre savoir-faire.'],
        'contact' => ['Contact', 'Contactez-nous en utilisant les coordonnées que nous vous avons communiquées.'],
    ],
    'EN' => [
        'home' => ['Welcome to @company@', 'Welcome to the @company@ website. Find information about our services and contact details here.'],
        'services' => ['Our services', 'We are happy to help with our services and personal support.'],
        'about_us' => ['About us', 'We are here to make care close and easy to understand. We listen, think along with you, and help with our professional knowledge.'],
        'contact' => ['Contact', 'Please contact us using the details we have provided.'],
    ],
    'DE' => [
        'home' => ['Willkommen bei @company@', 'Willkommen auf der Website von @company@. Hier finden Sie Informationen zu unseren Dienstleistungen und Kontaktdaten.'],
        'services' => ['Unsere Dienste', 'Wir unterstützen Sie gerne mit unseren Dienstleistungen und persönlicher Beratung.'],
        'about_us' => ['Über uns', 'Wir stehen für eine wohnortnahe und verständliche Versorgung. Wir hören zu, denken mit und helfen mit fachlichem Wissen.'],
        'contact' => ['Kontakt', 'Kontaktieren Sie uns über die Kontaktdaten, die wir Ihnen mitgeteilt haben.'],
    ],
];
$content = $defaults[$language][$page];
try {
    $result = db_query_params(
        'company_page.load',
        'SELECT title, body FROM ct_company_pages WHERE company_id = $1 AND page_key = $2 AND language_code = $3 AND is_published',
        [(int) $company['id'], $page, $language]
    );
} catch (GrompilDatabaseQueryException) {
    $result = false;
}
$custom = $result ? pg_fetch_assoc($result) : false;
if (!$custom && $language !== $company['default_language']) {
    try {
        $result = db_query_params(
            'company_page.load_default_language',
            'SELECT title, body FROM ct_company_pages WHERE company_id = $1 AND page_key = $2 AND language_code = $3 AND is_published',
            [(int) $company['id'], $page, (string) $company['default_language']]
        );
    } catch (GrompilDatabaseQueryException) {
        $result = false;
    }
    $custom = $result ? pg_fetch_assoc($result) : false;
}
$title = $custom && trim((string) $custom['title']) !== '' ? (string) $custom['title'] : str_replace('@company@', (string) $company['name'], $content[0]);
$bodyText = $custom ? (string) $custom['body'] : str_replace('@company@', (string) $company['name'], $content[1]);
$publicAddressHtml = '';
$publicContactsHtml = '';
if ($page === 'contact') {
try {
    $addressResult = db_query_params(
        'company_site.public_head_office',
        "SELECT street, house_number, box_number, postal_code, city, country_code
         FROM dt_company_locations
         WHERE company_id = $1 AND address_type_key = 'headquarters'
           AND is_primary AND is_public AND is_active
         LIMIT 1",
        [(int) $company['id']]
    );
    $address = $addressResult ? pg_fetch_assoc($addressResult) : false;
    if ($address) {
        $streetLine = trim((string) $address['street'] . ' ' . (string) $address['house_number']);
        if (trim((string) $address['box_number']) !== '') {
            $boxLabels = ['NL' => 'bus', 'FR' => 'boîte', 'EN' => 'box', 'DE' => 'Postfach'];
            $streetLine .= ' ' . $boxLabels[$language] . ' ' . trim((string) $address['box_number']);
        }
        $cityLine = trim((string) $address['postal_code'] . ' ' . (string) $address['city']);
        $countryCode = strtoupper((string) $address['country_code']);
        if ($countryCode !== '' && $countryCode !== 'BE') {
            $cityLine .= ' · ' . $countryCode;
        }
        $addressLines = array_filter([$streetLine, $cityLine], static fn (string $line): bool => $line !== '');
        if ($addressLines !== []) {
            $addressLabels = ['NL' => 'Adres', 'FR' => 'Adresse', 'EN' => 'Address', 'DE' => 'Adresse'];
            $publicAddressHtml = '<div class="kern-contact-row"><span class="kern-contact-label">'
                . e($addressLabels[$language]) . '</span><strong>'
                . implode('<br>', array_map('e', $addressLines)) . '</strong></div>';
        }
    }
    $contactResult = db_query_params(
        'company_site.public_contacts',
        'SELECT contact_type_key, contact_value, label FROM dt_company_contacts
         WHERE company_id = $1 AND is_active AND is_public
         ORDER BY sort_order, is_primary DESC, id',
        [(int) $company['id']]
    );
    $contactTypeLabels = [
        'NL' => ['email' => 'E-mail', 'facebook' => 'Facebook', 'fax' => 'Fax', 'linkedin' => 'LinkedIn', 'mobile' => 'Gsm', 'other' => 'Contact', 'phone' => 'Telefoon', 'website' => 'Website', 'whatsapp' => 'WhatsApp'],
        'FR' => ['email' => 'E-mail', 'facebook' => 'Facebook', 'fax' => 'Fax', 'linkedin' => 'LinkedIn', 'mobile' => 'GSM', 'other' => 'Contact', 'phone' => 'Téléphone', 'website' => 'Site web', 'whatsapp' => 'WhatsApp'],
        'EN' => ['email' => 'Email', 'facebook' => 'Facebook', 'fax' => 'Fax', 'linkedin' => 'LinkedIn', 'mobile' => 'Mobile', 'other' => 'Contact', 'phone' => 'Phone', 'website' => 'Website', 'whatsapp' => 'WhatsApp'],
        'DE' => ['email' => 'E-Mail', 'facebook' => 'Facebook', 'fax' => 'Fax', 'linkedin' => 'LinkedIn', 'mobile' => 'Mobil', 'other' => 'Kontakt', 'phone' => 'Telefon', 'website' => 'Website', 'whatsapp' => 'WhatsApp'],
    ];
    while ($contactResult && $contact = pg_fetch_assoc($contactResult)) {
        $type = (string) $contact['contact_type_key'];
        $value = trim((string) $contact['contact_value']);
        if ($value === '') {
            continue;
        }
        $href = match ($type) {
            'email' => 'mailto:' . $value,
            'phone', 'mobile' => 'tel:' . (preg_replace('/[^0-9+]/', '', $value) ?? ''),
            'website' => preg_match('/^https?:\/\//i', $value) === 1 ? $value : 'https://' . $value,
            default => '',
        };
        $displayValue = $type === 'website' ? preg_replace('/^https?:\/\//i', '', $value) : $value;
        $label = trim((string) $contact['label']);
        if ($label === '') {
            $label = $contactTypeLabels[$language][$type] ?? $contactTypeLabels[$language]['other'];
        }
        $valueHtml = $href !== ''
            ? '<a href="' . e($href) . '"' . ($type === 'website' ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . e((string) $displayValue) . '</a>'
            : e((string) $displayValue);
        $publicContactsHtml .= '<div class="kern-contact-row"><span class="kern-contact-label">' . e($label)
            . '</span><strong>' . $valueHtml . '</strong></div>';
    }
} catch (GrompilDatabaseQueryException) {
    $publicAddressHtml = '';
    $publicContactsHtml = '';
}
}
$navLabels = [
    'home' => ['NL' => 'Home', 'FR' => 'Accueil', 'EN' => 'Home', 'DE' => 'Startseite'],
    'services' => ['NL' => 'Diensten', 'FR' => 'Services', 'EN' => 'Services', 'DE' => 'Dienste'],
    'about_us' => ['NL' => 'Over ons', 'FR' => 'À propos', 'EN' => 'About us', 'DE' => 'Über uns'],
    'contact' => ['NL' => 'Contact', 'FR' => 'Contact', 'EN' => 'Contact', 'DE' => 'Kontakt'],
];
$nav = '';
foreach ($validPages as $key) {
    $nav .= '<a class="nav-link" href="index.php?c=' . rawurlencode($slug) . '&amp;page=' . $key . '">' . e($navLabels[$key][$language]) . '</a>';
}
$user = current_user();
$companyContext = $user === null ? null : current_company_context($user);
$identityHtml = '';
if ($user !== null) {
    $identityRole = (string) ($companyContext['company_role_name'] ?? $user['role_name'] ?? '');
    $identityHtml = '<span class="small text-secondary company-login-status">'
        . e(fn_t('dashboard_logged_in_as')) . ' <strong>' . e((string) $user['display_name'])
        . ($identityRole !== '' ? ' · ' . e($identityRole) : '') . '</strong></span>';
}
$logoutForm = '';
if ($user !== null) {
    $logoutForm = '<form method="post" action="logout.php" class="m-0">' . csrf_field()
        . '<input id=field-826774 type="hidden" name="c" value="' . e($slug) . '">'
        . '<button class="btn btn-sm btn-outline-secondary" type="submit">' . e(fn_t('nav_logout')) . '</button></form>';
}
if ($user === null) {
    $accountLinks = '<a class="btn btn-outline-primary" href="login.php?c=' . rawurlencode($slug) . '">'
        . e(fn_t('login_title')) . '</a> <a class="btn btn-primary" href="register.php?c=' . rawurlencode($slug) . '">'
        . e(fn_t('register_title')) . '</a>';
} elseif (is_platform_operator($user)) {
    $accountLinks = '<a class="btn btn-outline-primary" href="admin.php">' . e(fn_t('nav_admin')) . '</a>';
} elseif ($user['company_id'] !== null && $user['company_id'] !== (int) $company['id']) {
    $accountLinks = '<span class="company-access-message small text-secondary">' . e(fn_t('company_other_session')) . '</span>'
        . $logoutForm;
} elseif ($companyContext === null) {
    $accountLinks = '<span class="company-access-message small text-secondary">' . e(fn_t('company_access_pending')) . '</span>';
} elseif ((int) ($companyContext['company_role_level'] ?? 0) >= 200) {
    $accountLinks = $logoutForm;
} else {
    $accountLinks = '<a class="btn btn-outline-primary" href="dashboard.php">' . e(fn_t('workspace_label')) . '</a>';
}
$accountLinks = $identityHtml . $accountLinks;
$menuLabel = ['NL' => 'Menu', 'FR' => 'Menu', 'EN' => 'Menu', 'DE' => 'Menü'][$language];
$navLabel = ['NL' => 'Navigatie', 'FR' => 'Navigation', 'EN' => 'Navigation', 'DE' => 'Navigation'][$language];
$aboutStampHtml = $slug === 'helder'
    ? 'HELDERE<br>ZORG'
    : [
        'NL' => 'ZORG<br>DICHTBIJ', 'FR' => 'SOINS<br>PROCHES',
        'EN' => 'CARE<br>NEARBY', 'DE' => 'PFLEGE<br>VOR ORT',
    ][$language];
$pageContent = fn_templateRenderPath(fn_companySitePageTemplatePath($company, $page), [
    'company_name' => (string) $company['name'],
    'page_title' => $title,
    'company_slug' => $slug,
    '_page_body_html' => nl2br(e($bodyText)),
    '_public_address_html' => $publicAddressHtml,
    '_public_contacts_html' => $publicContactsHtml,
    '_no_public_contact_html' => $publicAddressHtml === '' && $publicContactsHtml === ''
        ? '<p class="kern-contact-empty">' . e([
            'NL' => 'De contactgegevens zijn nog niet gepubliceerd.',
            'FR' => 'Les coordonnées ne sont pas encore publiées.',
            'EN' => 'Contact details have not been published yet.',
            'DE' => 'Die Kontaktdaten wurden noch nicht veröffentlicht.',
        ][$language]) . '</p>'
        : '',
    '_services_link_label' => [
        'NL' => 'Bekijk onze diensten', 'FR' => 'Découvrir nos services',
        'EN' => 'Explore our services', 'DE' => 'Unsere Dienstleistungen',
    ][$language],
    '_contact_link_label' => [
        'NL' => 'Contact en adres', 'FR' => 'Contact et adresse',
        'EN' => 'Contact and address', 'DE' => 'Kontakt und Adresse',
    ][$language],
    '_sign_label' => [
        'NL' => 'Apotheek · live', 'FR' => 'Pharmacie · en direct',
        'EN' => 'Pharmacy · live', 'DE' => 'Apotheke · live',
    ][$language],
    '_sign_accessible_label' => [
        'NL' => 'Apothekerskruis met actuele datum en tijd', 'FR' => 'Croix de pharmacie avec la date et l’heure actuelles',
        'EN' => 'Pharmacy cross showing the current date and time', 'DE' => 'Apothekenkreuz mit aktuellem Datum und aktueller Uhrzeit',
    ][$language],
    '_home_note' => [
        'NL' => 'Persoonlijke zorg, dichtbij.', 'FR' => 'Des soins personnels, tout près.',
        'EN' => 'Personal care, close to home.', 'DE' => 'Persönliche Betreuung ganz in der Nähe.',
    ][$language],
    '_about_stamp_html' => $aboutStampHtml,
    '_about_eyebrow' => [
        'NL' => 'De apotheek', 'FR' => 'La pharmacie',
        'EN' => 'The pharmacy', 'DE' => 'Die Apotheke',
    ][$language],
    '_about_headline_html' => [
        'NL' => 'Een vertrouwd gezicht.<br>Een helder antwoord.',
        'FR' => 'Un visage familier.<br>Des réponses claires.',
        'EN' => 'A familiar face.<br>A clear answer.',
        'DE' => 'Ein vertrautes Gesicht.<br>Eine klare Antwort.',
    ][$language],
]);
echo fn_templateRenderPath(fn_companySiteLayoutTemplatePath($company), [
    'html_language' => strtolower($language),
    'page_title' => $title,
    'company_name' => (string) $company['name'],
    'company_slug' => $slug,
    '_navigation_html' => $nav,
    '_account_links_html' => $accountLinks,
    '_language_selector_html' => fn_languageSelector(),
    '_menu_label' => $menuLabel,
    '_nav_label' => $navLabel,
    '_page_content_html' => $pageContent,
]);

