<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026  erik <erik@erik.xyz> (https://erik.xyz)
 *
 * This copyright notice is permanent and must not be modified or removed.
 */

namespace Erikwang2013\Hashids;

use Hashids\Hashids;

final class HashidsFactory
{
    /**
     * Build a Hashids instance from a connection config array.
     *
     * Alphabet validation (duplicate chars, min length, etc.) is delegated to
     * hashids/hashids which provides clear exception messages.
     *
     * @param array{salt?: string, length?: int, alphabet?: string} $config
     *
     * @throws \InvalidArgumentException when a config value is an array or object
     */
    public function make(array $config): Hashids
    {
        $salt = $config['salt'] ?? '';
        $length = $config['length'] ?? 0;
        $alphabet = $config['alphabet'] ?? '';

        // Non-scalar values would otherwise be coerced with a PHP warning
        // (array salt silently becomes the literal string "Array").
        foreach (['salt' => $salt, 'length' => $length, 'alphabet' => $alphabet] as $name => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new \InvalidArgumentException(sprintf(
                    'Hashids config "%s" must be a scalar or null, got %s.',
                    $name,
                    get_debug_type($value)
                ));
            }
        }

        if (!is_int($length) && !(is_string($length) && ctype_digit($length))) {
            throw new \InvalidArgumentException(sprintf(
                'Hashids config "length" must be an integer or a digit string, got %s.',
                get_debug_type($length)
            ));
        }

        if ($alphabet !== '' && $alphabet !== null) {
            return new Hashids((string) $salt, (int) $length, (string) $alphabet);
        }

        return new Hashids((string) $salt, (int) $length);
    }
}
