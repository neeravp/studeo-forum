<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

use Studeo\Images\Rejection;

final class ForumImageException extends ForumException
{
    public static function uploadsDisabled(): self
    {
        return new self('Forum image uploads are disabled.');
    }

    public static function rejected(Rejection $reason): self
    {
        $message = match ($reason) {
            Rejection::NotAnImage => 'The uploaded file is not a valid image.',
            Rejection::DecodeFailed => 'The uploaded image could not be decoded.',
            Rejection::TypeNotAllowed => 'This image format is not allowed.',
            Rejection::TooManyBytes => 'The uploaded image exceeds the maximum allowed file size.',
            Rejection::TooManyPixels => 'The uploaded image exceeds the maximum allowed dimensions.',
        };

        return new self($message);
    }

    public static function storageFailed(string $reason): self
    {
        return new self("Forum image upload failed: {$reason}");
    }
}
