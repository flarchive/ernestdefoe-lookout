<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;

/** Validation errors in the member's language, naming this forum where a message needs it. */
class Messages
{
    public function __construct(private readonly TranslatorInterface $translator, private readonly SettingsRepositoryInterface $settings)
    {
    }

    /** @param array<string, int|string> $params */
    public function fail(string $field, string $key, array $params = []): never
    {
        throw new ValidationException([$field => $this->translator->trans($key, $params + ['forum' => Val::str($this->settings->get('forum_title'))])]);
    }
}
