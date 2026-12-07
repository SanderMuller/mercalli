<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Sources\Integrations;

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

    /** @var array<string, Integration> */
    private array $integrations = [];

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
