<?php

declare(strict_types=1);

namespace WPS\Translation;

class Translator
{
    private const MAX_TRANSLATE_LENGTH = 10000;
    private const RATE_LIMIT_PER_MINUTE = 30;
    private const ALLOWED_FORMATS = ['text', 'html'];

    /** @var array<string, mixed> */
    private static array $translations = [];
    /** @var array<int, string> */
    private static array $missingTranslations = [];

    public ?string $user_locale = null;
    public ?string $locale = null;

    public function __construct()
    {
        add_action('wp_ajax_translate', [$this, 'handleAjaxTranslate']);
        add_action('init', [$this, 'loadTranslationCatalog'], 10);

        if (is_admin() && (($_GET['debug'] ?? '') === 'translations')) {
            add_action('shutdown', [$this, 'shutdown']);
        }
    }

    public function handleAjaxTranslate(): void
    {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Action not allowed'], 403);
        }

        $text = isset($_POST['q']) ? wp_unslash($_POST['q']) : '';
        $format = isset($_POST['format']) ? (string) wp_unslash($_POST['format']) : 'text';

        if (!is_string($text) || trim($text) === '') {
            wp_send_json_error(['message' => 'Invalid text'], 400);
        }

        if (mb_strlen($text, 'UTF-8') > self::MAX_TRANSLATE_LENGTH) {
            wp_send_json_error(['message' => 'Max char 10000.'], 400);
        }

        if (!in_array($format, self::ALLOWED_FORMATS, true)) {
            wp_send_json_error(['message' => 'Format invalid'], 400);
        }

        $rateKey = 'wps_translate_rate_' . get_current_user_id();
        $count = (int) get_transient($rateKey);

        if ($count >= self::RATE_LIMIT_PER_MINUTE) {
            wp_send_json_error(['message' => 'Flooding'], 429);
        }

        set_transient($rateKey, $count + 1, 60);

        $this->translateText($text, $format);
    }

    public function loadTranslationCatalog(): void
    {
        $siteLocale = get_locale() ?: 'en_US';
        $this->user_locale = $this->locale = $this->extractPrimaryLanguage($siteLocale);

        if (is_user_logged_in() && is_admin()) {
            $this->user_locale = $this->extractPrimaryLanguage(get_user_locale());
        }

        $resource = WPS_YAML_TRANSLATION_FILES . '/wordpress.' . $this->user_locale . '.yaml';
        if (!is_file($resource)) {
            return;
        }

        $loaded = \WPS\Support\Yaml::load('wp_steroid_' . $this->user_locale, $resource);
        self::$translations = is_array($loaded) ? $loaded : [];
    }

    public function shutdown(): void
    {
        if (
            !empty(self::$missingTranslations)
            && WP_DEBUG
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        ) {
            echo "<!--\nMissing translations:\n\n"
                . implode("\n", array_unique(self::$missingTranslations))
                . "\n-->";
        }
    }

    /**
     * @param mixed $key
     * @return mixed
     */
    public static function translate($key)
    {
        if (!is_string($key)) {
            return '';
        }

        if (!isset(self::$translations[$key]) && !in_array($key, self::$missingTranslations, true)) {
            self::$missingTranslations[] = $key;
        }

        return self::$translations[$key] ?? $key;
    }

    public function translateText(string $text, string $format = 'text'): void
    {
        $normalizedText = str_replace("'", '`', $text);
        $targetLang = $this->locale ?? 'en';
        $response = false;
        $translatedText = false;

        if (defined('WP_GOOGLE_TRANSLATE_KEY') && WP_GOOGLE_TRANSLATE_KEY) {
            $response = wp_remote_post('https://translation.googleapis.com/language/translate/v2', [
                'headers' => [
                    'Content-Type' => 'application/json; charset=utf-8',
                    'X-goog-api-key' => (string) WP_GOOGLE_TRANSLATE_KEY,
                ],
                'body' => wp_json_encode([
                    'q' => $normalizedText,
                    'format' => $format,
                    'target' => $targetLang,
                ]),
            ]);

            if (!is_wp_error($response)) {
                $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
                $translatedText = $decoded['data']['translations'][0]['translatedText'] ?? false;
            }
        } elseif (defined('WP_DEEPL_KEY') && WP_DEEPL_KEY) {
            $deeplKey = (string) WP_DEEPL_KEY;
            $deeplEndpoint = str_ends_with($deeplKey, ':fx')
                ? 'https://api-free.deepl.com/v2/translate'
                : 'https://api.deepl.com/v2/translate';

            $payload = [
                'text' => [$normalizedText],
                'preserve_formatting' => true,
                'target_lang' => $targetLang,
            ];

            if ($format === 'html') {
                $payload['tag_handling'] = 'html';
                $payload['split_sentences'] = 'nonewlines';
                $payload['ignore_tags'] = ['br'];
            }

            $response = wp_remote_post($deeplEndpoint, [
                'headers' => [
                    'Authorization' => 'DeepL-Auth-Key ' . $deeplKey,
                    'Content-Type' => 'application/json',
                ],
                'body' => wp_json_encode($payload),
            ]);

            if (!is_wp_error($response)) {
                $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
                $translatedText = $decoded['translations'][0]['text'] ?? false;
            }
        }

        if ($response === false) {
            wp_send_json_error(['message' => 'response is empty']);
        }

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()]);
        }

        wp_send_json([
            'text' => $translatedText,
            'locale' => $targetLang,
        ]);
    }

    private function extractPrimaryLanguage(string $locale): string
    {
        $parts = explode('_', str_replace('-', '_', $locale));

        return $parts[0] !== '' ? $parts[0] : 'en';
    }
}
