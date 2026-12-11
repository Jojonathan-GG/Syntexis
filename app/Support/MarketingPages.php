<?php

namespace App\Support;

/**
 * The public marketing surface, in one place. The sitemap is built from this
 * list, so adding a page means adding it here — never a second hardcoded list.
 */
class MarketingPages
{
    /**
     * Route names of every public marketing page, in canonical order.
     *
     * @return array<int, string>
     */
    public static function paths(): array
    {
        return [
            'landing.index',
            'features.index',
            'integrations.index',
            'security.index',
            'about.index',
            'changelog.index',
            'pricing.index',
            'contact.show',
            'legal.terms',
            'legal.privacy',
        ];
    }
}
