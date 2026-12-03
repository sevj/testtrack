<?php

declare(strict_types=1);

namespace Testtrack\Screens;

use Symfony\Component\HttpFoundation\Request;

/**
 * The screens' texts, in English or in French. The back office reads the same files with Symfony's translator.
 *
 * @internal
 */
final readonly class Messages
{
    public const array LOCALES = ['en', 'fr'];

    /** @var array<string, string> */
    private array $messages;

    public function __construct(public string $locale)
    {
        /** @var array<string, string> $messages */
        $messages = require self::directory().'/testtrack.'.$locale.'.php';
        $this->messages = $messages;
    }

    public static function for(Request $request): self
    {
        return new self($request->getPreferredLanguage(self::LOCALES) ?? 'en');
    }

    public static function directory(): string
    {
        return \dirname(__DIR__, 2).'/translations';
    }

    /**
     * @param array<string, string|int> $parameters a message with "%count%" has two forms, "one|several"
     */
    public function get(string $key, array $parameters = []): string
    {
        $message = $this->messages[$key];
        if (isset($parameters['%count%'])) {
            $count = (int) $parameters['%count%'];
            // Zero is singular in French.
            $message = explode('|', $message)[1 === $count || (0 === $count && 'fr' === $this->locale) ? 0 : 1];
        }

        return strtr($message, array_map(strval(...), $parameters));
    }

    /**
     * What made a change that no call made, as Api, Database and Screens record it.
     */
    public function origin(?string $origin): string
    {
        [$kind, $name] = explode(' ', (string) $origin, 2) + [1 => ''];

        return match (true) {
            null === $origin => '—',
            'by hand' === $origin => $this->get('origin.hand'),
            'seed' === $kind, 'restore' === $kind => $this->get('origin.'.$kind, ['%name%' => $name]),
            default => $origin,
        };
    }
}
