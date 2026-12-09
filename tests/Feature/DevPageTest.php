<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use SanderMuller\Mercalli\Incidents\Category;
use SanderMuller\Mercalli\Incidents\DefaultCatalog;
use SanderMuller\Mercalli\Tests\TestCase;

final class DevPageTest extends TestCase
{
    public function test_without_a_url_the_guide_has_no_dev_page(): void
    {
        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringNotContainsString('The dev page', $this->generated('incidents.c4'));
    }

    public function test_the_categories_it_shows_name_the_dev_page_first(): void
    {
        config()->set('mercalli.dev_page', [
            'url' => 'https://app.example.com/dev',
            'shows' => [Category::Deploy->value => '  the release and commit that run ', Category::Cache->value => 'the Redis memory.'],
        ]);

        $this->command('mercalli:generate')->assertSuccessful();
        $incidents = $this->generated('incidents.c4');

        $this->assertStringContainsString('**Where to look:** The dev page (https://app.example.com/dev): the release and commit that run. Deployment log of the hosting platform;', $incidents);
        $this->assertStringContainsString('**Where to look:** The dev page (https://app.example.com/dev): the Redis memory. ', $incidents);
        $this->assertStringContainsString('**Where to look:** Sentry issues with SQLSTATE;', $incidents);
    }

    public function test_triage_names_the_dev_page(): void
    {
        config()->set('mercalli.dev_page', ['url' => '/dev', 'shows' => [Category::Deploy->value => 'the release that runs']]);
        $this->command('mercalli:generate')->assertSuccessful();

        $this->command('mercalli:triage', ['symptom' => ['deploy', 'hook', 'fails']])
            ->expectsOutputToContain('The dev page (/dev): the release that runs.')
            ->assertSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validUrls(): iterable
    {
        yield 'a URL with a path' => ['https://app.example.com/dev'];
        yield 'a URL without a path' => ['https://dev.example.com'];
        yield 'a path' => ['/dev'];
    }

    #[DataProvider('validUrls')]
    public function test_the_url_can_be_a_full_url_or_a_path(string $url): void
    {
        config()->set('mercalli.dev_page', ['url' => $url, 'shows' => [Category::Deploy->value => 'the release that runs']]);

        $this->command('mercalli:generate')->assertSuccessful();

        $this->assertStringContainsString("The dev page ({$url}): the release that runs.", $this->generated('incidents.c4'));
    }

    public function test_it_can_show_a_category_of_the_app_but_not_a_removed_one(): void
    {
        config()->set('mercalli.incidents', ['sso' => ['title' => 'SSO', 'symptoms' => 'SAML login fails.'], Category::Cache->value => false]);
        config()->set('mercalli.dev_page', ['url' => '/dev', 'shows' => ['sso' => 'the SAML certificate dates']]);

        $this->command('mercalli:generate')->assertSuccessful();
        $this->assertStringContainsString('The dev page (/dev): the SAML certificate dates.', $this->generated('incidents.c4'));

        config()->set('mercalli.dev_page.shows', [Category::Cache->value => 'the Redis memory']);

        $this->command('mercalli:generate')
            ->expectsOutputToContain('mercalli.dev_page.shows has unknown incident categories: cache.')
            ->assertFailed();
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalid(): iterable
    {
        yield 'not an array' => ['/dev', 'mercalli.dev_page must be an array with url and shows, or null.'];
        yield 'a url without a scheme' => [['url' => 'app.example.com/dev', 'shows' => [Category::Deploy->value => 'x']], 'mercalli.dev_page.url must be an http or https URL, or a path that starts with /.'];
        yield 'a protocol-relative URL' => [['url' => '//other.example.com/dev', 'shows' => [Category::Deploy->value => 'x']], 'mercalli.dev_page.url must be an http or https URL'];
        yield 'a url that is not text' => [['url' => 42, 'shows' => [Category::Deploy->value => 'x']], 'mercalli.dev_page.url must be an http or https URL'];
        yield 'a typo in a key' => [['link' => '/dev'], 'mercalli.dev_page has unknown keys: link. Known: url, shows.'];
        yield 'nothing it shows' => [['url' => '/dev', 'shows' => []], 'mercalli.dev_page.shows must map one or more incident categories'];
        yield 'a list instead of a map' => [['url' => '/dev', 'shows' => ['the release']], 'mercalli.dev_page.shows must map one or more incident categories'];
        yield 'an unknown category' => [['url' => '/dev', 'shows' => ['releases' => 'x']], 'mercalli.dev_page.shows has unknown incident categories: releases. Known: ai,'];
    }

    #[DataProvider('invalid')]
    public function test_an_invalid_dev_page_stops_the_run(mixed $devPage, string $message): void
    {
        config()->set('mercalli.dev_page', $devPage);

        $this->command('mercalli:generate')
            ->expectsOutputToContain($message)
            ->assertFailed();
    }

    public function test_the_category_enum_lists_every_built_in_category(): void
    {
        $this->assertSame(array_keys(DefaultCatalog::categories(true)), array_map(static fn (Category $category): string => $category->value, Category::cases()));
    }
}
