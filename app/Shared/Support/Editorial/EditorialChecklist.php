<?php

namespace App\Shared\Support\Editorial;

/**
 * What a reviewer confirms before a review is recorded. Every item must be
 * ticked; the confirmed list is stored with the review.
 */
final class EditorialChecklist
{
    public const ITEMS = [
        'original' => 'Original: our own explanation, measurements or examples, not rewritten from another site',
        'useful' => 'Useful: answers a real question a visitor has, with practical steps or examples',
        'accurate' => 'Accurate: facts, numbers and product details checked against their current sources',
        'authorship' => 'Clear authorship: the author shown is the person responsible for the content',
        'links' => 'Links: internal and external links work and point to the right pages',
        'images' => 'Images: relevant, with alt text, and we have the right to use them',
        'references' => 'References: sources are linked where a claim needs one',
        'readable' => 'Readable: clear headings, one H1, no placeholder or unfinished text',
    ];

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::ITEMS;
    }
}
