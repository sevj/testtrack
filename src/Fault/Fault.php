<?php

declare(strict_types=1);

namespace Testtrack\Fault;

/**
 * Something going wrong, on demand: a status (503), or one of the constants.
 */
final readonly class Fault
{
    /** A proxy's HTML error page. */
    public const string HTML = 'html';
    /** 429 with Retry-After. */
    public const string RATE_LIMITED = 'rate-limited';
    /** The tokens given so far stop working. */
    public const string REVOKE_TOKENS = 'revoke-tokens';
    /** Handled, answered late. */
    public const string SLOW = 'slow';
    /** Handled, then the connection is cut in the middle of the answer. */
    public const string LOST_ANSWER = 'lost-answer';

    public const array KINDS = [self::HTML, self::RATE_LIMITED, self::REVOKE_TOKENS, self::SLOW, self::LOST_ANSWER];

    public function __construct(public string $kind, public int $seconds = 5)
    {
        if (!\in_array($kind, self::KINDS, true) && 1 !== preg_match('/^[45]\d\d$/D', $kind)) {
            throw new \InvalidArgumentException(\sprintf('Unknown fault "%s": a 4xx or 5xx status, or one of %s.', $kind, implode(', ', self::KINDS)));
        }
    }
}
