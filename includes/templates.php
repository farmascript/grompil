<?php
/**
 * @date_cre: Wed 2026-10-14 21:01:27
 * @date_mut: Sat 2026-12-19
 *
 * @credit_software: Lieven Maus
 * @credit_code: chatGPT, codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Loads HTML templates and fills their placeholders with page data.
 *
 * https://dw.grompil.com/!saas/doku.php?id=broncode:includes:templates
 */

declare(strict_types=1);

require_once __DIR__ . '/dokuwiki.php';

/**
 * Load the active language strings for the current request.
 *
 * @return array
 */
function fn_loadLanguage(): array
{
    $available = ['NL', 'FR', 'EN', 'DE'];
    $requestedSlug = trim((string) ($_GET['c'] ?? ''));
    $requestedCompany = $requestedSlug !== ''
        ? resolve_company_slug($requestedSlug, false)
        : null;
    $requestedLanguage = strtoupper(trim((string) ($_GET['lang'] ?? '')));
    if (in_array($requestedLanguage, $available, true)) {
        $_SESSION['language_preference_set'] = true;
        $_SESSION['language'] = $requestedLanguage;
    }

    $sessionLanguage = strtoupper((string) ($_SESSION['language'] ?? ''));
    if (!empty($_SESSION['language_preference_set']) && in_array($sessionLanguage, $available, true)) {
        $language = $sessionLanguage;
    } elseif ($requestedCompany !== null
        && in_array(strtoupper((string) $requestedCompany['default_language']), $available, true)) {
        $language = strtoupper((string) $requestedCompany['default_language']);
    } else {
        $language = in_array($sessionLanguage, $available, true) ? $sessionLanguage : 'NL';
    }
    $_SESSION['language'] = $language;
    $translations = array_replace(
        fn_readSourceLanguage($language),
        fn_readLanguageFile($language)
    );
    $companyId = (int) ($_SESSION['active_company_id'] ?? 0);
    if ($requestedCompany !== null) {
        $companyId = (int) $requestedCompany['id'];
    }
    if ($companyId > 0) {
        set_database_tenant_context($companyId, (string) ($_SESSION['user_code'] ?? ''), false);
        $companyFile = fn_companyLanguageFilePath($companyId, $language);
        if (is_file($companyFile)) {
            $arrSubst = [];
            require $companyFile;
            $translations = array_replace($translations, $arrSubst);
        }
    }
    $fallback = array_replace(
        fn_readSourceLanguage('EN'),
        fn_readLanguageFile('EN')
    );
    foreach ($fallback as $key => $value) {
        if (!isset($translations[$key]) || trim((string) $translations[$key]) === '') {
            $translations[$key] = $value;
        }
    }
    $translations['html_language'] = strtolower($language);
    return $translations;
}

/**
 * Return the application version string.
 *
 * @return string
 */
function fn_appVersion(): string
{
    static $version = null;
    if ($version !== null) {
        return $version;
    }

    $versionFile = dirname(__DIR__) . '/VERSION';
    $candidate = is_file($versionFile) ? trim((string) @file_get_contents($versionFile)) : '';
    $version = preg_match('/^\d+\.\d+\.\d+$/D', $candidate) === 1 ? $candidate : '0.1.0';
    return $version;
}

/**
 * Build the path to a general language file.
 *
 * @param string $language The language code.
 * @return string
 */
function fn_languageFilePath(string $language): string
{
    $language = strtoupper($language);
    if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
        throw new InvalidArgumentException('Invalid language code.');
    }
    $directory = getenv('GROMPIL_LANGUAGE_DIR') ?: dirname(__DIR__) . '/src/lang';
    return rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'lang_' . strtolower($language) . '.php';
}

/**
 * Build the path to a company-specific language file.
 *
 * @param int $companyId The company database ID.
 * @param string $language The language code.
 * @return string
 */
function fn_companyLanguageFilePath(int $companyId, string $language): string
{
    if ($companyId < 1 || !in_array(strtoupper($language), ['NL', 'FR', 'EN', 'DE'], true)) {
        throw new InvalidArgumentException('Invalid company or language code.');
    }
    $base = getenv('GROMPIL_LANGUAGE_DIR') ?: dirname(__DIR__) . '/src/lang';
    return rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'companies'
        . DIRECTORY_SEPARATOR . $companyId . DIRECTORY_SEPARATOR . 'lang_' . strtolower($language) . '.php';
}

/**
 * Read a general language file and return its translations.
 *
 * @param string $language The language code.
 * @return array
 */
function fn_readLanguageFile(string $language): array
{
    $language = strtoupper($language);
    $path = fn_languageFilePath($language);
    if (!is_file($path)) {
        $path = dirname(__DIR__) . '/src/lang/lang_' . strtolower($language) . '.php';
    }
    if (!is_file($path) && $language !== 'EN') {
        $path = dirname(__DIR__) . '/src/lang/lang_en.php';
    }
    if (!is_file($path)) {
        return [];
    }
    $arrSubst = [];
    require $path;
    return $arrSubst;
}

/**
 * Read the source language strings used as translation defaults.
 *
 * @param string $language The language code.
 * @return array
 */
function fn_readSourceLanguage(string $language): array
{
    $path = dirname(__DIR__) . '/src/lang/lang_' . strtolower($language) . '.php';
    if (!is_file($path)) {
        return [];
    }
    $arrSubst = [];
    require $path;
    return $arrSubst;
}

/**
 * Return the translation seed for a language.
 *
 * @param string $language The language code.
 * @return array
 */
function fn_translationSeed(string $language): array
{
    $language = strtoupper($language);
    if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
        throw new InvalidArgumentException('Invalid language code.');
    }
    $dutch = fn_readSourceLanguage('NL');
    $english = fn_readSourceLanguage('EN');
    $source = fn_readSourceLanguage($language);
    $keys = array_unique(array_merge(array_keys($dutch), array_keys($english), array_keys($source)));
    $seed = [];
    foreach ($keys as $key) {
        $seed[$key] = $key === 'html_language'
            ? strtolower($language)
            : (string) ($source[$key] ?? ($language === 'EN' ? $dutch[$key] ?? '' : ''));
    }
    return $seed;
}

/**
 * Write generated language content to its target file.
 *
 * @param string $target The destination file path.
 * @param string $content The content to write.
 * @return bool
 */
function fn_publishLanguageFile(string $target, string $content): bool
{
    $temporary = $target . '.' . bin2hex(random_bytes(8)) . '.tmp';
    if (@file_put_contents($temporary, $content, LOCK_EX) === false) {
        return false;
    }
    if (@rename($temporary, $target)) {
        return true;
    }
    if (DIRECTORY_SEPARATOR === '\\' && @copy($temporary, $target)) {
        @unlink($temporary);
        return true;
    }
    @unlink($temporary);
    return false;
}

/**
 * Export the merged translations for a general language.
 *
 * @param string $language The language code.
 * @return bool
 */
function fn_exportLanguageFile(string $language): bool
{
    try {
        $result = db_query_params(
            'translations.export_general',
            'SELECT "key", "value" FROM ft_substitutions WHERE company_id = 0 AND code = $1 ORDER BY "key"',
            [$language]
        );
    } catch (GrompilDatabaseQueryException) {
        return false;
    }
    if (!$result) {
        return false;
    }
    // Keep the application source strings as defaults. The database may only
    // contain a subset of translations (for example, newly managed dd_varia
    // labels), so exporting it alone would erase other language entries.
    $translations = fn_readSourceLanguage($language);
    while ($row = pg_fetch_assoc($result)) {
        $translations[$row['key']] = $row['value'];
    }
    $target = fn_languageFilePath($language);
    $directory = dirname($target);
    if (!is_dir($directory) || !is_writable($directory)) {
        return false;
    }
    $content = "<?php\n\n\$arrSubst = " . var_export($translations, true) . ";\n";
    return fn_publishLanguageFile($target, $content);
}

/**
 * Read the company-specific overrides that are active at runtime.
 *
 * @param int $companyId The company database ID.
 * @param string $language The language code.
 * @return array
 */
function fn_readCompanyLanguageOverrides(int $companyId, string $language): array
{
    $target = fn_companyLanguageFilePath($companyId, $language);
    if (!is_file($target)) {
        return [];
    }
    $arrSubst = [];
    require $target;
    if (!is_array($arrSubst)) {
        return [];
    }
    return array_filter(
        $arrSubst,
        static fn ($value, $key): bool => $key !== 'html_language'
            && preg_match('/^[a-zA-Z0-9_.-]{1,120}$/', (string) $key) === 1
            && is_scalar($value),
        ARRAY_FILTER_USE_BOTH
    );
}

/**
 * Publish company-specific overrides to their runtime language file.
 *
 * @param int $companyId The company database ID.
 * @param string $language The language code.
 * @param array $translations The override values.
 * @return bool
 */
function fn_publishCompanyLanguageOverrides(int $companyId, string $language, array $translations): bool
{
    $target = fn_companyLanguageFilePath($companyId, $language);
    $directory = dirname($target);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        return false;
    }
    if (!is_writable($directory)) {
        return false;
    }
    if ($translations === []) {
        return !is_file($target) || @unlink($target);
    }
    $content = "<?php\n\n\$arrSubst = " . var_export($translations, true) . ";\n";
    return fn_publishLanguageFile($target, $content);
}

/**
 * Return the translated text for a key in the active language.
 *
 * @param string $key The translation key.
 * @return string
 */
function fn_t(string $key): string
{
    return (string) ($GLOBALS['grompilTranslations'][$key] ?? $key);
}

/**
 * Return a translated text for an explicitly selected language.
 *
 * @param string $key The translation key.
 * @param string $language The requested language code.
 * @return string
 */
function fn_tForLanguage(string $key, string $language): string
{
    static $cache = [];
    $language = strtoupper($language);
    if (!in_array($language, ['NL', 'FR', 'EN', 'DE'], true)) {
        $language = 'NL';
    }
    if (!isset($cache[$language])) {
        $translations = fn_readSourceLanguage($language);
        $publishedPath = fn_languageFilePath($language);
        if (is_file($publishedPath)) {
            $arrSubst = [];
            require $publishedPath;
            $translations = array_replace($translations, $arrSubst);
        }

        $companyId = (int) ($_SESSION['active_company_id'] ?? 0);
        if ($companyId > 0) {
            $companyPath = fn_companyLanguageFilePath($companyId, $language);
            if (is_file($companyPath)) {
                $arrSubst = [];
                require $companyPath;
                $translations = array_replace($translations, $arrSubst);
            }
        }

        $fallback = array_replace(fn_readSourceLanguage('EN'), fn_readLanguageFile('EN'));
        foreach ($fallback as $fallbackKey => $fallbackValue) {
            if (!isset($translations[$fallbackKey]) || trim((string) $translations[$fallbackKey]) === '') {
                $translations[$fallbackKey] = $fallbackValue;
            }
        }
        $cache[$language] = $translations;
    }

    return (string) ($cache[$language][$key] ?? $key);
}

/**
 * Format a date or timestamp for compact, localized display in the GUI.
 * Timestamps are converted to the configured application time zone before display.
 *
 * @param ?string $value A database date or timestamp.
 * @return string
 */
function fn_formatDateDisplay(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    try {
        $date = (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone(date_default_timezone_get()));
    } catch (Throwable $exception) {
        return $value;
    }

    $language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
    $weekdayNames = [
        'NL' => ['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo'],
        'FR' => ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'],
        'EN' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        'DE' => ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'],
    ];
    $weekdays = $weekdayNames[$language] ?? $weekdayNames['EN'];
    $weekday = $weekdays[(int) $date->format('N') - 1];
    $formatted = $weekday . ' ' . $date->format('d-m-Y');

    if (preg_match('/(?:T|\s)\d{2}:\d{2}/', $value) === 1) {
        $formatted .= ' ' . $date->format('H:i');
    }

    return $formatted;
}

/**
 * Return the age in completed years on a given date.
 *
 * @param ?string $birthDateValue The birth date value.
 * @param ?string $dateValue The date value.
 *
 * @return ?int The resulting identifier.
 */
function fn_ageAtDate(?string $birthDateValue, ?string $dateValue): ?int
{
    $birthDateValue = trim((string) $birthDateValue);
    $dateValue = trim((string) $dateValue);
    if ($birthDateValue === '' || $dateValue === '') {
        return null;
    }

    $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateValue);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
    if ($birthDate === false || $birthDate->format('Y-m-d') !== $birthDateValue
        || $date === false || $date->format('Y-m-d') !== $dateValue || $date < $birthDate) {
        return null;
    }

    return $birthDate->diff($date)->y;
}

/**
 * Format a death date with the age reached, when a valid birth date is known.
 *
 * @param ?string $birthDateValue The birth date value.
 * @param ?string $deathDateValue The death date value.
 *
 * @return string The resulting text.
 */
function fn_formatDeathDateDisplay(?string $birthDateValue, ?string $deathDateValue): string
{
    $deathDateDisplay = fn_formatDateDisplay($deathDateValue);
    if ($deathDateDisplay === '') {
        return '';
    }
    $age = fn_ageAtDate($birthDateValue, $deathDateValue);
    return $deathDateDisplay . ($age !== null ? ' (' . $age . ')' : '');
}

/**
 * Render the language selector control.
 *
 * @param string $class The CSS class attribute for the control.
 * @return string
 */
function fn_languageSelector(string $class = 'form-select form-select-sm w-auto'): string
{
    $language = strtoupper((string) ($_SESSION['language'] ?? 'NL'));
    $classes = trim($class . ' language-selector');
    $html = '<select id="language-select" name="lang" class="' . e($classes) . '" aria-label="Language" data-language-parameter="lang">';
    foreach (['NL', 'FR', 'EN', 'DE'] as $option) {
        $selected = $option === $language ? ' selected' : '';
        $html .= '<option value="' . $option . '"' . $selected . '>' . $option . '</option>';
    }
    return $html . '</select>';
}

/**
 * Determine whether a template token appears in visible HTML text.
 *
 * @param string $html The HTML content to inspect.
 * @param int $offset The byte offset within the HTML string.
 * @return bool
 */
function fn_templateTokenIsVisibleText(string $html, int $offset): bool
{
    $before = substr($html, 0, $offset);
    $lastOpen = strrpos($before, '<');
    $lastClose = strrpos($before, '>');

    if ($lastOpen !== false && ($lastClose === false || $lastOpen > $lastClose)) {
        return false;
    }

    foreach (['title', 'script', 'style', 'textarea'] as $tag) {
        $open = strripos($before, '<' . $tag);
        $close = strripos($before, '</' . $tag . '>');
        if ($open !== false && ($close === false || $open > $close)) {
            return false;
        }
    }

    return true;
}

/**
 * Determine whether a template token belongs to static text rather than an interactive control.
 *
 * @param string $html The HTML content to inspect.
 * @param int $offset The byte offset within the HTML string.
 * @return bool
 */
function fn_templateTokenShouldSkipTab(string $html, int $offset): bool
{
    $before = substr($html, 0, $offset);
    preg_match_all('/<\s*(\/?)\s*([a-z][a-z0-9:-]*)\b([^>]*)>/i', $before, $tags, PREG_SET_ORDER);
    $stack = [];
    $voidTags = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

    foreach ($tags as $tagMatch) {
        $tagName = strtolower($tagMatch[2]);
        if ($tagMatch[1] === '/') {
            for ($index = count($stack) - 1; $index >= 0; $index--) {
                if ($stack[$index]['name'] === $tagName) {
                    array_splice($stack, $index);
                    break;
                }
            }
            continue;
        }
        if (!in_array($tagName, $voidTags, true) && !str_ends_with(trim($tagMatch[3]), '/')) {
            $stack[] = ['name' => $tagName, 'attributes' => $tagMatch[3]];
        }
    }

    foreach ($stack as $ancestor) {
        if (in_array($ancestor['name'], ['label', 'legend', 'p', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            return true;
        }
        if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', $ancestor['attributes'], $classMatch) === 1
            && preg_match('/(?:^|\s)(?:form-label|form-text|card-header|modal-title)(?:\s|$)/', $classMatch[1]) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Render a template file after replacing its tokens.
 *
 * @param string $path The application-relative path or filesystem path.
 * @param array $values The values used to render the template.
 * @return string
 */
function fn_templateRenderPath(string $path, array $values = []): string
{
    $html = file_get_contents($path);
    if ($html === false) {
        grompil_show_error(500, 72805, 'Een paginaonderdeel kon niet worden geladen. Neem contact op met de beheerder.', 'Pagina niet beschikbaar');
    }
    $values = array_merge(['_asset_base_href' => e(fn_appBaseHref())], $values);
    $translations = $GLOBALS['grompilTranslations'] ?? [];

    static $showTranslationKeyTooltips = null;
    if ($showTranslationKeyTooltips === null) {
        $user = current_user();
        $managementPermissions = [
            'company.users.manage',
            'company.roles.manage',
            'company.translations.manage',
            'company.settings.manage',
        ];
        $companyPermissions = is_array($user['company_role_permissions'] ?? null)
            ? $user['company_role_permissions']
            : [];
        $showTranslationKeyTooltips = $user !== null && (
            is_platform_operator($user)
            || (int) ($user['role_level'] ?? 100) < 100
            || array_intersect($managementPermissions, $companyPermissions) !== []
        );
    }

    $rendered = preg_replace_callback(
        '/@([A-Za-z0-9_]+)@/',
        static function (array $match) use ($html, $translations, $values, $showTranslationKeyTooltips): string {
            $key = $match[1][0];
            $token = $match[0][0];
            $offset = $match[0][1];
            $tooltipTabIndex = fn_templateTokenShouldSkipTab($html, $offset) ? '-1' : '0';

            if (preg_match('/^_page_help_html_(users|dev|testers|extern)_([0-9]+)$/D', $key, $helpMatch) === 1) {
                return fn_dokuwikiIcon($helpMatch[1], $helpMatch[2]);
            }

            if (array_key_exists($key, $values)) {
                if (str_starts_with($key, '_')) {
                    return (string) $values[$key];
                }
                $value = e((string) $values[$key]);
                if (
                    $showTranslationKeyTooltips
                    && array_key_exists($key, $translations)
                    && fn_templateTokenIsVisibleText($html, $offset)
                ) {
                    return '<span data-bs-toggle="tooltip" title="' . e($key) . '" data-bs-title="' . e($key)
                        . '" tabindex="' . $tooltipTabIndex . '">' . $value . '</span>';
                }
                return $value;
            }

            if (!array_key_exists($key, $translations)) {
                return $token;
            }

            $translated = e((string) $translations[$key]);
            if (
                !$showTranslationKeyTooltips
                || !fn_templateTokenIsVisibleText($html, $offset)
            ) {
                return $translated;
            }

            return '<span data-bs-toggle="tooltip" title="' . e((string) $key) . '" data-bs-title="' . e((string) $key)
                . '" tabindex="' . $tooltipTabIndex . '">' . $translated . '</span>';
        },
        $html,
        -1,
        $count,
        PREG_OFFSET_CAPTURE
    );

    return $rendered ?? $html;
}

/**
 * Load and render a template by name.
 *
 * @param string $file The template or source file name.
 * @param array $values The values used to render the template.
 * @return string
 */
function fn_templateRender(string $file, array $values = []): string
{
    return fn_templateRenderPath(dirname(__DIR__) . '/tmpl/core/' . basename($file), $values);
}

/**
 * Return the selected template variant for a module.
 *
 * The dispensing variant is selected per company in ct_company_preferences.
 * Missing, inactive, or unavailable choices use `standard`.
 *
 * @param string $module The module identifier.
 * @param ?int $companyId Optional company identifier; defaults to the active company.
 * @return string
 */
function fn_moduleTemplateVariant(string $module, ?int $companyId = null): string
{
    if (preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $module) !== 1) {
        return 'standard';
    }

    $variant = 'standard';
    if ($module === 'dispensing') {
        $companyId ??= (int) ($_SESSION['active_company_id'] ?? 0);
        static $companyVariants = [];
        if ($companyId > 0) {
            if (!array_key_exists($companyId, $companyVariants)) {
                try {
                    $result = db_query_params(
                        'module_template.company_variant',
                        'SELECT preference.dispensing_template_key
                         FROM ct_company_preferences AS preference
                         JOIN ft_dd_varia AS lookup_item
                           ON lookup_item.list_key = preference.dispensing_template_list_key
                          AND lookup_item."key" = preference.dispensing_template_key
                          AND lookup_item.is_active
                         WHERE preference.company_id = $1',
                        [$companyId]
                    );
                    $row = $result ? pg_fetch_assoc($result) : false;
                    $companyVariants[$companyId] = is_array($row)
                        ? (string) $row['dispensing_template_key']
                        : 'standard';
                } catch (Throwable $exception) {
                    error_log('Could not read company template variant: ' . $exception->getMessage());
                    $companyVariants[$companyId] = 'standard';
                }
            }
            $variant = $companyVariants[$companyId];
        }
    }

    if (!is_string($variant) || preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $variant) !== 1) {
        return 'standard';
    }

    $variantDirectory = dirname(__DIR__) . '/tmpl/modules/' . $module . '/' . $variant;
    return is_dir($variantDirectory) ? $variant : 'standard';
}

/**
 * Render a module template from its selected variant, falling back to standard.
 *
 * Variant templates may override only the components they change. Missing
 * components inherit the standard version, so designers can work incrementally.
 *
 * @param string $module The module identifier.
 * @param string $file The template filename.
 * @param array $values The values used to render the template.
 * @return string
 */
function fn_moduleTemplateRender(string $module, string $file, array $values = []): string
{
    if (
        preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $module) !== 1
        || basename($file) !== $file
        || preg_match('/^[A-Za-z0-9_-]+\.html$/D', $file) !== 1
    ) {
        grompil_show_error(500, 72805, 'Een paginaonderdeel kon niet worden geladen. Neem contact op met de beheerder.', 'Pagina niet beschikbaar');
    }

    $moduleDirectory = dirname(__DIR__) . '/tmpl/modules/' . $module;
    $variant = fn_moduleTemplateVariant($module);
    $templatePath = $moduleDirectory . '/' . $variant . '/' . $file;
    if (!is_file($templatePath) && $variant !== 'standard') {
        $templatePath = $moduleDirectory . '/standard/' . $file;
    }
    if (!is_file($templatePath)) {
        grompil_show_error(500, 72805, 'Een paginaonderdeel kon niet worden geladen. Neem contact op met de beheerder.', 'Pagina niet beschikbaar');
    }

    return fn_templateRenderPath($templatePath, $values);
}

/**
 * Return the application base path as an HTML href prefix.
 *
 * @return string
 */
function fn_appBaseHref(): string
{
    $projectRoot = realpath(dirname(__DIR__));
    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($projectRoot !== false && $scriptFile !== false) {
        $projectPrefix = rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with(strtolower($scriptFile), strtolower($projectPrefix))) {
            $relativeScript = str_replace('\\', '/', substr($scriptFile, strlen($projectPrefix)));
            $suffix = '/' . $relativeScript;
            if (str_ends_with(strtolower($scriptName), strtolower($suffix))) {
                $base = substr($scriptName, 0, -strlen($suffix));
                return rtrim($base, '/') . '/';
            }
        }
    }

    $scriptDirectory = str_replace('\\', '/', dirname($scriptName));
    if (str_ends_with($scriptDirectory, '/scripts')) {
        $scriptDirectory = substr($scriptDirectory, 0, -strlen('/scripts'));
    }
    return rtrim($scriptDirectory, '/') . '/';
}

/**
 * Resolve an allow-listed template from a company, theme, or default theme.
 *
 * @param array $company The company record.
 * @param string $template The template.
 *
 * @return string The resulting text.
 */
function fn_companyThemeTemplatePath(array $company, string $template): string
{
    $base = dirname(__DIR__) . '/tmpl';
    $allowedTemplate = $template === 'store.html'
        || $template === 'site/layout.html'
        || preg_match('/^site\/pages\/(?:home|services|about_us|contact)\.html$/', $template) === 1;
    if (!$allowedTemplate) {
        grompil_show_error(500, 72805, 'Een paginaonderdeel kon niet worden geladen. Neem contact op met de beheerder.', 'Pagina niet beschikbaar');
    }

    $companyId = (int) ($company['id'] ?? 0);
    if ($companyId > 0) {
        $companyTemplate = $base . '/companies/' . $companyId . '/' . $template;
        if (is_file($companyTemplate)) {
            return $companyTemplate;
        }
    }
    $theme = (string) ($company['store_theme'] ?? 'default');
    if (preg_match('/^[a-z0-9_-]{1,64}$/', $theme) === 1) {
        $themeTemplate = $base . '/themes/' . $theme . '/' . $template;
        if (is_file($themeTemplate)) {
            return $themeTemplate;
        }
    }
    return $base . '/themes/default/' . $template;
}

/**
 * Resolve the company public-site layout.
 *
 * @param array $company The company record.
 * @return string
 */
function fn_companySiteLayoutTemplatePath(array $company): string
{
    return fn_companyThemeTemplatePath($company, 'site/layout.html');
}

/**
 * Resolve a page body template for the company public site.
 *
 * @param array $company The company record.
 * @param string $page The public page key.
 * @return string
 */
function fn_companySitePageTemplatePath(array $company, string $page): string
{
    return fn_companyThemeTemplatePath($company, 'site/pages/' . $page . '.html');
}

/**
 * Resolve the storefront template for a company.
 *
 * @param array $company The company record.
 * @return string
 */
function fn_companyStoreTemplatePath(array $company): string
{
    return fn_companyThemeTemplatePath($company, 'store.html');
}

/**
 * Resolve the public URL for a company storefront image.
 *
 * @param array $company The company record.
 * @param string $field The image field name.
 * @return string
 */
function fn_companyStoreImageUrl(array $company, string $field): string
{
    $allowedFields = ['store_logo_file', 'store_hero_image_file'];
    if (!in_array($field, $allowedFields, true)) {
        return '';
    }
    $filename = (string) ($company[$field] ?? '');
    if ($filename === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,126}\\.(?:jpe?g|png|webp|gif)$/i', $filename) !== 1) {
        return '';
    }
    $companyId = (int) ($company['id'] ?? 0);
    $directory = dirname(__DIR__) . '/media/companies/' . $companyId;
    if ($companyId < 1 || !is_file($directory . '/' . $filename)) {
        return '';
    }
    return 'media/companies/' . $companyId . '/' . rawurlencode($filename);
}

/**
 * Render the available storefront theme options.
 *
 * @param string $selected The selected theme identifier.
 * @return string
 */
function fn_companyStoreThemeOptions(string $selected = 'default'): string
{
    $themes = ['default' => fn_t('company_theme_default')];
    $directory = dirname(__DIR__) . '/tmpl/themes';
    foreach (glob($directory . '/*/store.html') ?: [] as $template) {
        $theme = basename(dirname($template));
        if (preg_match('/^[a-z0-9_-]{1,64}$/', $theme) === 1) {
            $labelKey = 'company_theme_' . $theme;
            $translatedLabel = fn_t($labelKey);
            $themes[$theme] = $translatedLabel !== $labelKey
                ? $translatedLabel
                : ucfirst(str_replace(['-', '_'], ' ', $theme));
        }
    }
    $html = '';
    foreach ($themes as $theme => $label) {
        $html .= '<option value="' . e($theme) . '"' . ($theme === $selected ? ' selected' : '') . '>'
            . e($label) . '</option>';
    }
    return $html;
}

/**
 * Render the shared page header and open the main content area.
 *
 * @param string $title The response title.
 * @param array $user The authenticated user record.
 * @param bool $fullWidth The full width.
 *
 * @return void No value is returned.
 */
function page_start(string $title, array $user, bool $fullWidth = false): void
{
    $company = current_company_context($user);
    $GLOBALS['grompilPageUser'] = $user;
    $GLOBALS['grompilPageCompany'] = $company;
    $GLOBALS['grompilPageFunctionKeyModule'] = fn_currentFunctionKeyModulePath();
    if (!isset($_SESSION['bookmark_sync_nonce']) || !is_string($_SESSION['bookmark_sync_nonce'])
        || preg_match('/^[a-f0-9]{32}$/', $_SESSION['bookmark_sync_nonce']) !== 1) {
        $_SESSION['bookmark_sync_nonce'] = bin2hex(random_bytes(16));
    }
    $bookmarkSyncMeta = '<meta name="grompil-bookmark-sync" content="'
        . e((string) $_SESSION['bookmark_sync_nonce']) . '" data-base-href="'
        . e(fn_appBaseHref()) . '" data-company-id="'
        . e((string) ($company['id'] ?? 0)) . '" data-language="'
        . e(strtolower((string) ($_SESSION['language'] ?? 'NL'))) . '">';
    $isPlatformOperator = is_platform_operator($user);
    $GLOBALS['grompilPageFooterShowIp'] = $isPlatformOperator
        || ($company !== null && has_company_permission('company.settings.manage', $company, $user));
    $userName = trim((string) ($user['display_name'] ?? '')) ?: (string) ($user['email'] ?? '');
    $roleName = trim((string) ($company['company_role_name'] ?? ''));
    if ($roleName === '') {
        $roleName = $isPlatformOperator
            ? fn_t('manager_platform_operator')
            : (string) ($user['role_name'] ?? '');
    }
    $userContextLabel = trim($userName . ($roleName !== '' ? ' · ' . $roleName : ''));
    $companyTooltip = $company !== null
        ? e(fn_t('company_id_tooltip') . '#' . (string) $company['id'])
        : '';
    $managerCatalogPath = __DIR__ . '/../url-manager/index.html';
    $managerCatalogVersion = is_file($managerCatalogPath)
        ? substr((string) hash_file('sha256', $managerCatalogPath), 0, 16)
        : '1';
    $companyPublic = $company !== null
        && in_array(strtolower((string) ($company['is_public'] ?? '')), ['1', 't', 'true', 'yes'], true);
    $publicSiteUrl = fn_appBaseHref();
    if ($companyPublic && !empty($company['slug'])) {
        $publicSiteUrl .= 'index.php?c=' . rawurlencode((string) $company['slug']);
    }
    $publicSiteButton = $company === null || $companyPublic
        ? '<a class="btn btn-outline-secondary btn-sm" href="' . e($publicSiteUrl)
            . '" target="_blank" rel="noopener noreferrer" data-bs-toggle="tooltip"'
            . ' data-bs-placement="bottom" data-bs-title="' . e($publicSiteUrl)
            . '">' . e(fn_t('nav_public_site')) . '</a>'
        : '';
    $platformLeaveCompanyButton = '';
    $platformChooseCompanyButton = '';
    if ($isPlatformOperator && $company !== null) {
        $platformLeaveCompanyButton = '<form method="post" action="' . e(fn_appBaseHref() . 'select-company.php')
            . '" class="m-0" data-company-choice data-active-company-id="'
            . e((string) ($_SESSION['active_company_id'] ?? 0)) . '" data-target-company-id="0" data-warning="'
            . e(fn_t('platform_leave_company_warning')) . '">'
            . csrf_field()
            . '<input id=field-906901 type="hidden" name="action" value="leave_company_context">'
            . '<button class="btn btn-outline-secondary btn-sm" type="submit">'
            . e(fn_t('platform_leave_company')) . '</button></form>';
    }
    if ($isPlatformOperator && $company === null) {
        $platformChooseCompanyButton = '<a class="btn btn-outline-secondary btn-sm" href="'
            . e(fn_appBaseHref() . 'select-company.php') . '">' . e(fn_t('company_select')) . '</a>';
    }
    echo fn_templateRender('html_head.html', [
        '_page_title' => e($title . ' · Grompil'),
        'html_language' => strtolower((string) ($_SESSION['language'] ?? 'NL')),
        '_bookmark_sync_meta_html' => $bookmarkSyncMeta,
    ]);
    echo fn_templateRender('header.html', [
        '_main_container_class' => $fullWidth ? 'container-fluid' : 'container',
        '_app_version' => e(fn_appVersion()),
        '_csrf_field_html' => csrf_field(),
        '_logout_company_field_html' => $company !== null
            ? '<input id=field-855664 type="hidden" name="c" value="' . e((string) $company['slug']) . '">'
            : '',
        '_logout_tooltip' => e(fn_t('nav_logout') . ' · ' . $userName),
        '_language_selector_html' => fn_languageSelector(),
        'workspace_label' => fn_t('workspace_label'),
        'manager_home_label' => fn_t('manager_home'),
        '_public_site_button_html' => $publicSiteButton,
        '_platform_leave_company_html' => $platformLeaveCompanyButton,
        '_platform_choose_company_html' => $platformChooseCompanyButton,
        '_manager_href' => e(fn_appBaseHref() . 'url-manager/index.html?v=' . $managerCatalogVersion
            . '&lang=' . rawurlencode(strtolower((string) ($_SESSION['language'] ?? 'NL')))),
        '_company_badge_html' => $company !== null
            ? '<span class="btn btn-success btn-sm company-context-badge" title="' . $companyTooltip
                . '" data-bs-toggle="tooltip" data-bs-placement="bottom" data-bs-title="' . $companyTooltip . '">'
                . ($isPlatformOperator ? e(fn_t('company_context_for')) : '') . e((string) $company['name']) . '</span>'
            : '',
        '_user_context_html' => $userContextLabel !== ''
            ? '<span class="small text-secondary user-context-label" aria-label="Ingelogd als ' . e($userContextLabel) . '">' . e($userContextLabel) . '</span>'
            : '',
    ]);
}

/**
 * Render the shared page footer and close the document.
 *
 * @return void
 */
function page_end(): void
{
    $functionKeyModule = $GLOBALS['grompilPageFunctionKeyModule'] ?? null;
    $functionKeyBarHtml = is_string($functionKeyModule)
        ? fn_renderPageFunctionKeyBar($functionKeyModule, $GLOBALS['grompilPageCompany'] ?? null)
        : '';
    if ($functionKeyBarHtml !== '') {
        echo $functionKeyBarHtml;
    }
    $ipHtml = '';
    if (!empty($GLOBALS['grompilPageFooterShowIp'])) {
        $ipAddress = grompil_client_ip_address();
        $ipHtml = '<span class="app-footer-ip">IP-adres: <code>'
            . e($ipAddress !== '' ? $ipAddress : 'onbekend')
            . '</code></span>';
    }
    echo '<footer class="app-footer"><div class="container d-flex flex-wrap justify-content-between gap-2">'
        . '<span>&copy; 1981–' . e(date('Y')) . ' Grompil</span>' . $ipHtml
        . '</div></footer>';
    echo fn_templateRender('cookie_footer.html');
    if ($functionKeyBarHtml !== '' && $functionKeyModule !== 'dispense.php') {
        echo '<script src="' . e(fn_appBaseHref() . 'assets/function-keys.js?v=' . rawurlencode(fn_appVersion())) . '"></script>';
    }
    echo fn_templateRender('html_foot.html');
}

