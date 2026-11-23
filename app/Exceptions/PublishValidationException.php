<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by ScheduledDiscussionPublisher::assertPublishable() when a due item
 * cannot safely become public. The failing field is carried so the batch runner
 * can write it to scheduled_discussions.last_error.
 */
class PublishValidationException extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }

    public static function for(string $field, string $message): self
    {
        return new self($field, $message);
    }
}
