<?php

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WordPress-era URLs that Search Console still reports as 404 or
 * "crawled - not indexed" permanently redirect to their current pages.
 */
class LegacyUrlRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_wordpress_urls_permanently_redirect(): void
    {
        $map = [
            '/contact-us' => '/contact',
            '/about-us' => '/about',
            '/solutions' => '/services',
            '/references' => '/portfolio',
            '/comments/feed' => '/blog/feed',
            '/feed' => '/blog/feed',
            '/author/softphoriaadmin' => '/about',
            '/category/uncategorized' => '/blog',
            '/category/news/page/2' => '/blog',
        ];

        foreach ($map as $from => $to) {
            $this->get($from)->assertStatus(301)->assertRedirect($to);
        }
    }
}
