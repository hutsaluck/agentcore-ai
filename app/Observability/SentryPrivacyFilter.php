<?php

namespace App\Observability;

use Sentry\Event;

final class SentryPrivacyFilter
{
    public static function strip(Event $event): ?Event
    {
        $message = $event->getMessage();
        if (! is_string($message) || ! preg_match('/^agentcore\.failure\.[A-Za-z0-9_]+$/D', $message)) {
            return null;
        }

        return Event::createEvent($event->getId())
            ->setMessage($message)
            ->setLevel($event->getLevel())
            ->setRelease($event->getRelease())
            ->setEnvironment($event->getEnvironment());
    }
}
