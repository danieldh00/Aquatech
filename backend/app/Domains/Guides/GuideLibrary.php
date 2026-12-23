<?php

namespace App\Domains\Guides;

use UnexpectedValueException;

/**
 * The guides that ship with the app, shown on the test environment only (TESTDATA=aan, ADR 0167): once a feature is
 * tested and released nobody needs its guide any more.
 */
final class GuideLibrary
{
    public function isOpen(): bool
    {
        return config('app.testdata') === true;
    }

    /**
     * Every guide, in the order of the file names; empty outside the test environment.
     *
     * @return list<Guide>
     */
    public function all(): array
    {
        if (! $this->isOpen()) {
            return [];
        }
        $guides = [];
        foreach (glob(resource_path('guides/*.php')) ?: [] as $file) {
            $guide = require $file;
            $guides[] = $guide instanceof Guide ? $guide : throw new UnexpectedValueException("No guide in {$file}");
        }

        return $guides;
    }
}
