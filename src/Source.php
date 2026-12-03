<?php

declare(strict_types=1);

namespace Testtrack;

/**
 * How a definition knows a rule of the API it simulates.
 */
enum Source: string
{
    /** Nobody confirmed it: a question to ask the partner. */
    case Assumed = 'assumed';
    /** The partner's documentation says so. */
    case Documented = 'documented';
    /** Seen in a request or an answer the partner gave. */
    case Example = 'example';
    /** Seen on the real API. */
    case Verified = 'verified';
}
