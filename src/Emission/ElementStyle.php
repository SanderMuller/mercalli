<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Emission;

use SanderMuller\Mercalli\Model\Architecture;
use SanderMuller\Mercalli\Model\Element;
use SanderMuller\Mercalli\Model\Id;

/**
 * The color and icon of an element on the map. The color tells the realm at a glance: the app,
 * a hosting platform, an outside service, or a person. The icon tells the technology.
 */
final readonly class ElementStyle
{
    /** A light gray for the parts outside the app: the built-in gray colors are as dark as the app's own parts. */
    public const string EXTERNAL_COLOR = 'external';

    public const string EXTERNAL_COLOR_VALUE = '#94a3b8';

    /** Top-level containers outside the app's own code. */
    private const array EXTERNAL_CONTAINERS = ['integrations', 'storage'];

    /**
     * Pattern on the technology and title → LikeC4 icon. The first match wins, so a specific
     * service comes before the platform that hosts it.
     */
    private const array ICONS = [
        '/\bsqs\b/' => 'tech:aws-sqs',
        '/\blambda\b/' => 'tech:aws-lambda',
        '/\bapi gateway\b/' => 'tech:aws-api-gateway',
        '/\belasticache\b/' => 'tech:aws-elasticache',
        '/\bcloudfront\b/' => 'tech:aws-cloudfront',
        '/\broute ?53\b/' => 'tech:aws-route53',
        '/\bdynamodb\b/' => 'tech:aws-dynamodb',
        '/\beventbridge\b/' => 'tech:aws-eventbridge',
        '/\baurora\b/' => 'tech:aws-aurora',
        '/\brds\b/' => 'tech:aws-rds',
        '/\bs3\b/' => 'tech:aws-s3',
        '/\bmysql\b/' => 'tech:mysql',
        '/\bredis\b/' => 'tech:redis',
        '/\bgithub actions\b/' => 'tech:github-actions',
        '/\b(laravel|vapor)\b/' => 'tech:laravel',
        '/\bopenai\b/' => 'tech:openai',
        '/\banthropic\b/' => 'tech:anthropic',
        '/\bmistral\b/' => 'tech:mistral-ai',
        '/\bsentry\b/' => 'tech:sentry',
        '/\bstripe\b/' => 'tech:stripe',
        '/\bvimeo\b/' => 'tech:vimeo',
        '/\byoutube\b/' => 'tech:youtube',
        '/\blinkedin\b/' => 'tech:linkedin',
        '/\bpusher\b/' => 'tech:pusher',
        '/\bintercom\b/' => 'tech:intercom',
        '/\bjira\b/' => 'tech:jira',
        '/\bfont ?awesome\b/' => 'tech:font-awesome',
        '/\bazure\b/' => 'tech:microsoft-azure',
        '/\bmicrosoft\b/' => 'tech:microsoft',
        '/\bgoogle\b/' => 'tech:google',
    ];

    private function __construct(
        public ?string $color,
        public ?string $icon,
    ) {}

    public static function of(Element $element, Architecture $architecture): self
    {
        return new self(self::color($element, $architecture), self::icon($element));
    }

    /** @return list<string> the lines of the `style` block, empty when the element keeps the default style */
    public function lines(): array
    {
        return array_values(array_filter([
            $this->color === null ? null : "color {$this->color}",
            $this->icon === null ? null : "icon {$this->icon}",
        ]));
    }

    private static function color(Element $element, Architecture $architecture): ?string
    {
        if ($element->kind === 'actor') {
            return 'green';
        }

        $container = Id::container($element->id);

        return match (true) {
            $container === null => null,
            isset($architecture->platforms[$container]) => 'indigo',
            in_array($container, self::EXTERNAL_CONTAINERS, true) => self::EXTERNAL_COLOR,
            default => null,
        };
    }

    private static function icon(Element $element): ?string
    {
        $haystack = strtolower("{$element->technology} {$element->title}");

        foreach (self::ICONS as $pattern => $icon) {
            if (preg_match($pattern, $haystack) === 1) {
                return $icon;
            }
        }

        return null;
    }
}
