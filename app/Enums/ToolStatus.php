<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Draft: being prepared, never public. Published: public at /tools/{slug}.
 * Unpublished: taken down but kept in the admin.
 */
enum ToolStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case Unpublished = 'unpublished';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'Editorial review',
            self::Approved => 'Approved',
            self::Published => 'Published',
            self::Unpublished => 'Unpublished',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InReview => 'info',
            self::Approved => 'primary',
            self::Published => 'success',
            self::Unpublished => 'warning',
        };
    }
}
