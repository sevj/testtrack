<?php

declare(strict_types=1);

namespace Testtrack\Screens;

use Symfony\Component\HttpFoundation\Request;

/**
 * Any page open in the browser could send a form to the screens: only their own forms are accepted.
 *
 * @internal
 */
final class SameOrigin
{
    public static function check(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        if (null !== $site) {
            return 'same-origin' === $site;
        }
        $origin = $request->headers->get('Origin');

        return null === $origin || $origin === $request->getSchemeAndHttpHost();
    }
}
