<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;
use League\CommonMark\Extension\Table\TableExtension;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class VehicleDescriptionSanitizer
{
    public static function sanitize(?string $description): string
    {
        if ($description === null || $description === '') {
            return '';
        }

        $containsHtml = preg_match('/<(?:p|div|h[1-6]|ul|ol|li|a|strong|em|br|blockquote|table|thead|tbody|tr|th|td)\b[^>]*>/i', $description) === 1;
        $containsMarkdown = preg_match('/(?:^|\n)(?:#{1,6}\s|[-*+]\s|\d+[.)]\s|\|[^\n]*\|)|\*\*[^*]+\*\*|\[[^\]]+\]\([^)]+\)/m', $description) === 1;

        if (! $containsHtml && ! $containsMarkdown) {
            return sprintf(
                '<div class="vehicle-description-plain">%s</div>',
                htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        if (! $containsHtml) {
            $description = Str::markdown($description, [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ], [new TableExtension]);
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        return (new HtmlSanitizer($config))->sanitize($description);
    }
}
