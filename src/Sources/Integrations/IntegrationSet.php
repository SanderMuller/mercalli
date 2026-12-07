<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Integrations;

use Illuminate\Support\Str;

final class IntegrationSet
{
    /** Names of integrations that often have no package. A route segment, namespace or config key with this name finds them. */
    public const array KEYWORDS = [
        'caliper' => 'Caliper',
        'cmi5' => 'cmi5',
        'lti' => 'LTI',
        'oidc' => 'OpenID Connect',
        'saml' => 'SAML',
        'scim' => 'SCIM',
        'scorm' => 'SCORM',
        'xapi' => 'xAPI',
    ];

    /** Vendor names that a headline of the key gets wrong, by integration key. */
    public const array TITLES = [
        'assemblyai' => 'AssemblyAI',
        'deepseek' => 'DeepSeek',
        'elevenlabs' => 'ElevenLabs',
        'fontawesome' => 'FontAwesome',
        'jw_player' => 'JW Player',
        'linkedin_openid' => 'LinkedIn OpenID',
        'openai' => 'OpenAI',
        'openrouter' => 'OpenRouter',
        'sparkpost' => 'SparkPost',
        'twitter_oauth_2' => 'Twitter OAuth 2',
        'typesafe' => 'TypeSafe',
        'voyageai' => 'VoyageAI',
        'xai' => 'xAI',
        'youtube' => 'YouTube',
    ];

    /** Integration keys of AI vendors: tagged for the AI incident category. */
    public const array AI = [
        'anthropic', 'assemblyai', 'aws_bedrock', 'azure_openai', 'cohere', 'deepgram', 'deepseek', 'elevenlabs', 'gemini',
        'groq', 'jina', 'mistral', 'ollama', 'openai', 'openrouter', 'replicate', 'typesafe', 'voyageai', 'xai',
    ];

    /** Integration keys of file storage vendors: tagged for the storage incident category. */
    public const array STORAGE = ['azure_blob_storage'];

    /** Category → title. Integrations sit one level below their category, so the integrations view stays narrow. */
    public const array CATEGORIES = [
        'ai' => 'AI',
        'identity' => 'Identity and SSO',
        'learning' => 'Learning standards',
        'messaging' => 'Email and messaging',
        'monitoring' => 'Monitoring',
        'other' => 'Other',
        'payments' => 'Payments',
        'search' => 'Search',
        'storage' => 'File storage',
        'video' => 'Video platforms',
    ];

    /** Integration key → category, for known vendors other than the AI and storage ones. */
    public const array CATEGORY_OF = [
        'algolia' => 'search',
        'blue_billywig' => 'video',
        'bugsnag' => 'monitoring',
        'caliper' => 'learning',
        'cmi5' => 'learning',
        'intercom' => 'messaging',
        'linkedin_openid' => 'identity',
        'lti' => 'learning',
        'mailgun' => 'messaging',
        'mandrill' => 'messaging',
        'meilisearch' => 'search',
        'mollie' => 'payments',
        'nightwatch' => 'monitoring',
        'openid_connect' => 'identity',
        'paddle' => 'payments',
        'postmark' => 'messaging',
        'pusher' => 'messaging',
        'resend' => 'messaging',
        'reverb' => 'messaging',
        'saml' => 'identity',
        'scim' => 'identity',
        'scorm' => 'learning',
        'sentry' => 'monitoring',
        'slack' => 'messaging',
        'sparkpost' => 'messaging',
        'tawk' => 'messaging',
        'stripe' => 'payments',
        'twilio' => 'messaging',
        'vimeo' => 'video',
        'wistia' => 'video',
        'jw_player' => 'video',
        'xapi' => 'learning',
        'youtube' => 'video',
    ];

    /** @var array<string, Integration> */
    private array $integrations = [];

    /** The title of an integration that only a config key or code reference names. */
    public static function title(string $name): string
    {
        return self::KEYWORDS[strtolower($name)] ?? self::TITLES[Integration::keyOf($name)] ?? Str::headline($name);
    }

    public function add(string $title): Integration
    {
        return $this->integrations[Integration::keyOf($title)] ??= new Integration($title);
    }

    /** The integration that `$name` names: by its own key, or through a keyword that leads to it. */
    public function existing(string $name): ?Integration
    {
        $name = strtolower($name);

        return $this->integrations[Integration::keyOf(self::KEYWORDS[$name] ?? $name)] ?? null;
    }

    /** Like existing(), but a keyword adds its integration when it is not there yet. */
    public function named(string $name): ?Integration
    {
        $name = strtolower($name);

        if (! isset(self::KEYWORDS[$name])) {
            return $this->existing($name);
        }

        return $this->add(self::KEYWORDS[$name]);
    }

    /**
     * @return array<string, Integration> sorted by key
     */
    public function all(): array
    {
        ksort($this->integrations);

        return $this->integrations;
    }
}
